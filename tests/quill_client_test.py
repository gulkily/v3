"""Failure boundaries that do not require a live forum; HTTP/GPG flows are in QuillClientTest."""
import argparse
import importlib.util
from contextlib import redirect_stderr
import io
from pathlib import Path
import sys
import tempfile
import unittest
from unittest.mock import patch

sys.dont_write_bytecode = True
spec = importlib.util.spec_from_file_location('quill', Path(__file__).resolve().parents[1] / 'public/quill.py')
quill = importlib.util.module_from_spec(spec)
spec.loader.exec_module(quill)


def png(width, height):
    import struct, zlib
    def chunk(kind, data):
        return struct.pack('>I', len(data)) + kind + data + struct.pack('>I', zlib.crc32(kind + data))
    rows = b''.join(b'\x00' + b'\xff\xff\xff' * width for _ in range(height))
    return (b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>IIBBBBB', width, height, 8, 2, 0, 0, 0))
            + chunk(b'IDAT', zlib.compress(rows)) + chunk(b'IEND', b''))


def jpeg_header(width, height):
    """Header-only baseline JPEG: SOI, APP0, SOF0 with the size, a start of scan and EOI."""
    app0 = b'\xff\xe0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00'
    sof0 = b'\xff\xc0\x00\x11\x08' + height.to_bytes(2, 'big') + width.to_bytes(2, 'big') + b'\x03' + b'\x01\x11\x00\x02\x11\x01\x03\x11\x01'
    sos = b'\xff\xda\x00\x0c\x03\x01\x00\x02\x11\x03\x11\x00\x3f\x00'
    return b'\xff\xd8' + app0 + sof0 + sos + b'\x00' + b'\xff\xd9'


def png_chunk(kind, data):
    import struct, zlib
    return struct.pack('>I', len(data)) + kind + data + struct.pack('>I', zlib.crc32(kind + data))


def with_text_chunk(data):
    """Insert a tEXt metadata chunk after IHDR."""
    return data[:33] + png_chunk(b'tEXt', b'Comment\x00secret place') + data[33:]


def exif_app1(orientation):
    """APP1 segment with a little-endian EXIF IFD holding one Orientation entry."""
    tiff = b'II*\x00\x08\x00\x00\x00' + b'\x01\x00' + b'\x12\x01\x03\x00\x01\x00\x00\x00' + orientation.to_bytes(2, 'little') + b'\x00\x00' + b'\x00\x00\x00\x00'
    body = b'Exif\x00\x00' + tiff
    return b'\xff\xe1' + (len(body) + 2).to_bytes(2, 'big') + body


def with_app1(jpeg, orientation):
    return jpeg[:2] + exif_app1(orientation) + jpeg[2:]


class PreparedFormatTest(unittest.TestCase):
    def test_body_cannot_supply_missing_format_header(self):
        meta = {'Site': 'https://forum.example', 'Identity-ID': 'openpgp:test', 'Body-Format': 'markdown'}
        args = argparse.Namespace(command='reply', thread='t1', parent=None, timeout=5)
        profile = (200, 'Identity-ID: openpgp:test\n', {})
        record = 'Post-ID: r1\nBody-Format: plain\n\nBody-Format: markdown\n'
        with patch.object(quill, 'request', return_value=profile), \
                patch.object(quill, 'api', return_value={'canonical_record': record}) as api, \
                patch.object(quill, 'sign') as sign:
            with self.assertRaisesRegex(quill.ClientError, 'Prepared body format differs'):
                quill.prepared_post(None, meta, args, None, None, 'Body-Format: markdown')
        self.assertEqual('markdown', api.call_args[0][2]['body_format'])
        sign.assert_not_called()


class ImageAttachmentTest(unittest.TestCase):
    """Without Pillow: already-prepared PNG/JPEG only, metadata removed. With Pillow: like image_prepare.js."""

    def prepare(self, data, use_pillow=False):
        with tempfile.TemporaryDirectory() as directory:
            path = Path(directory) / 'image'
            path.write_bytes(data)
            if use_pillow:
                return quill.prepare_image(path)
            with patch.object(quill, 'pillow', return_value=None):
                return quill.prepare_image(path)

    def test_reference_line_matches_the_browser_format(self):
        import hashlib
        data = png(3, 2)
        line = quill.image_reference(data, 'png', (3, 2), "Tools card (live) it's fine!*")
        self.assertEqual('Image-v1: %s png %d 3 2 Tools%%20card%%20%%28live%%29%%20it%%27s%%20fine%%21%%2A' % (hashlib.sha256(data).hexdigest(), len(data)), line)
        for description in ('x' * 501, 'tab\there'):
            with self.assertRaisesRegex(quill.ClientError, '500 bytes'):
                quill.image_reference(data, 'png', (3, 2), description)

    def test_without_pillow_png_metadata_is_removed_and_pixels_kept(self):
        data = with_text_chunk(png(3, 2))
        prepared, kind, size, note = self.prepare(data)
        self.assertEqual(('png', (3, 2)), (kind, size))
        self.assertNotIn(b'tEXt', prepared)
        self.assertNotIn(b'secret place', prepared)
        self.assertEqual(png(3, 2), prepared)
        self.assertIn('Pillow not installed', note)

    def test_without_pillow_jpeg_exif_is_removed_and_rotated_photos_refused(self):
        jpeg = jpeg_header(640, 480)
        prepared, kind, size, _ = self.prepare(with_app1(jpeg, 1))
        self.assertEqual(('jpg', (640, 480), jpeg), (kind, size, prepared))
        with self.assertRaisesRegex(quill.ClientError, 'stored rotated'):
            self.prepare(with_app1(jpeg, 6))

    def test_without_pillow_limits_name_pillow_as_the_fix(self):
        for data, message in [(b'GIF89a' + b'\x00' * 20, 'PNG or JPEG only'), (png(2049, 1), '2048 pixels per side \\(this one is 2049 x 1\\)'),
                              (b'\xff\xd8\xff\xe0\x00\x02', 'readable JPEG'), (b'', '32 MiB')]:
            with self.assertRaisesRegex(quill.ClientError, message):
                self.prepare(data)
        with patch.object(quill, 'IMAGE_MAX_BYTES', 10), self.assertRaisesRegex(quill.ClientError, '5 MiB'):
            self.prepare(png(2, 2))


@unittest.skipUnless(quill.pillow(), 'Pillow not installed')
class PillowImagePrepareTest(unittest.TestCase):
    def prepare(self, data):
        with tempfile.TemporaryDirectory() as directory:
            path = Path(directory) / 'image'
            path.write_bytes(data)
            return quill.prepare_image(path)

    def encode(self, image, fmt, **options):
        import io
        out = io.BytesIO()
        image.save(out, fmt, **options)
        return out.getvalue()

    def test_large_png_is_resized_to_2048_and_stays_png(self):
        from PIL import Image
        prepared, kind, size, note = self.prepare(self.encode(Image.new('RGB', (3000, 1000), 'white'), 'PNG'))
        self.assertEqual(('png', (2048, 682)), (kind, size))
        self.assertEqual((2048, 682), Image.open(__import__('io').BytesIO(prepared)).size)
        self.assertIn('Pillow', note)

    def test_rotated_jpeg_is_turned_upright_and_loses_exif(self):
        from PIL import Image
        exif = Image.Exif()
        exif[0x0112] = 6
        prepared, kind, size, _ = self.prepare(self.encode(Image.new('RGB', (400, 300), 'red'), 'JPEG', exif=exif.tobytes()))
        self.assertEqual(('jpg', (300, 400)), (kind, size))
        self.assertNotIn(b'Exif', prepared)

    def test_other_formats_become_png_and_alpha_survives(self):
        from PIL import Image
        prepared, kind, size, _ = self.prepare(self.encode(Image.new('RGBA', (20, 10), (0, 0, 0, 0)), 'WEBP', lossless=True))
        self.assertEqual(('png', (20, 10)), (kind, size))
        self.assertEqual('RGBA', Image.open(__import__('io').BytesIO(prepared)).mode)

    def test_shrinks_by_steps_until_under_the_byte_limit(self):
        from PIL import Image
        import random
        noise = Image.frombytes('RGB', (300, 300), random.Random(1).randbytes(300 * 300 * 3))
        with patch.object(quill, 'IMAGE_MAX_BYTES', 120000):
            prepared, kind, size, _ = self.prepare(self.encode(noise, 'PNG'))
        self.assertLessEqual(len(prepared), 120000)
        self.assertLess(size[0], 300)
        self.assertIn(size[0], [int(300 * 0.8 ** step) for step in range(1, 8)])


class ImageRequestTest(unittest.TestCase):
    def test_multipart_sends_fields_from_files_and_the_image(self):
        seen = {}
        def fake_run(command, input=None, stdout=None, stderr=None):
            seen['command'] = command
            seen['parts'] = {}
            for index, item in enumerate(command):
                if item == '--form':
                    name, value = command[index + 1].split('=', 1)
                    seen['parts'][name] = Path(value[1:]).read_text() if value.startswith('<') else value
            Path(command[command.index('--output') + 1]).write_text('{"status":"ok","post_id":"thread-1"}')
            Path(command[command.index('--dump-header') + 1]).write_text('')
            return argparse.Namespace(returncode=0, stdout=b'200', stderr=b'')
        with patch.object(quill.subprocess, 'run', side_effect=fake_run), patch.object(quill.shutil, 'which', return_value='/usr/bin/curl'):
            quill.request('https://forum.example', '/api/create_prepared_post', {'canonical_record': '@not-a-file\n<nor this'}, 5, {'image': ('/tmp/x.png', 'image/png')})
        self.assertNotIn('--data-binary', seen['command'])
        self.assertEqual('@not-a-file\n<nor this', seen['parts']['canonical_record'])
        self.assertEqual('@/tmp/x.png;type=image/png', seen['parts']['image'])


class ClientFailureTest(unittest.TestCase):
    def test_unrecognized_discovery_never_selects_legacy(self):
        for response in [(200, '<html>lobby</html>', {}), (503, '{"status":"busy"}', {}),
                         (404, 'not found', {}), (200, 'POST /api/create_signed_post', {})]:
            with patch.object(quill, 'request', return_value=response):
                with self.assertRaises(quill.ClientError):
                    quill.discover('https://forum.example')

    def test_unknown_read_is_not_missing(self):
        for response in [(404, '<html>proxy</html>', {}), (200, 'post not found', {}),
                         (200, 'Post-ID: wrong\n\nhello\n', {})]:
            with patch.object(quill, 'request', return_value=response):
                with self.assertRaises(quill.ClientError):
                    quill.read_post('https://forum.example', 'post-id')

    def test_long_or_invalid_delay_does_not_retry_early(self):
        args = argparse.Namespace(timeout=1, retries=2)
        for delay in ('120', 'nan', 'not-a-date'):
            with patch.object(quill, 'request', return_value=(503, '{"status":"busy","error":"busy"}', {'retry-after': delay})) as send, patch.object(quill.time, 'sleep') as sleep:
                with self.assertRaises(quill.ClientError):
                    quill.api('https://forum.example', '/api/create_signed_post', {}, args)
                self.assertEqual(1, send.call_count)
                sleep.assert_not_called()

    def test_nonbusy_failures_are_never_retried(self):
        args = argparse.Namespace(timeout=1, retries=5)
        for status, text in [(400, '{"status":"error","error":"invalid"}'), (403, '{}'), (404, '{}'),
                             (500, '{}'), (503, '{"status":"error"}'), (200, 'malformed'), (200, '[]')]:
            with patch.object(quill, 'request', return_value=(status, text, {})) as send:
                with self.assertRaises(quill.ClientError):
                    quill.api('https://forum.example', '/api/create_signed_post', {}, args)
                self.assertEqual(1, send.call_count)

    def curl_exits(self, codes):
        """A fake curl that fails with each code in turn, then answers 200."""
        calls = []

        def fake_run(command, input=None, stdout=None, stderr=None):
            calls.append(input)
            if len(calls) <= len(codes):
                return argparse.Namespace(returncode=codes[len(calls) - 1], stdout=b'', stderr=b'curl: (35) Recv failure: Connection reset by peer')
            Path(command[command.index('--output') + 1]).write_text('ok\n')
            Path(command[command.index('--dump-header') + 1]).write_text('HTTP/1.1 200 OK\r\n')
            return argparse.Namespace(returncode=0, stdout=b'200', stderr=b'')
        return calls, fake_run

    def test_connection_that_never_sent_is_tried_again(self):
        for code in quill.CONNECT_FAILURES:
            calls, fake_run = self.curl_exits([code] * 4)
            with patch.object(quill.subprocess, 'run', side_effect=fake_run), patch.object(quill.shutil, 'which', return_value='/usr/bin/curl'), \
                    patch.object(quill.time, 'sleep') as sleep, redirect_stderr(io.StringIO()) as err:
                status, text, _ = quill.one_request('https://forum.example', '/api/create_reply', {'body': 'x'})
            self.assertEqual((200, 'ok\n'), (status, text))
            self.assertEqual(5, len(calls))
            self.assertEqual(1, len(set(calls)), 'every try sends the same bytes')
            self.assertEqual([((1,),), ((2,),), ((4,),), ((8,),)], sleep.call_args_list)
            self.assertIn('Retry: connection failed before sending (curl exit %s); waiting 1 seconds (1/4)' % code, err.getvalue())
            self.assertIn('waiting 8 seconds (4/4)', err.getvalue())

    def test_connection_failures_stop_after_five_tries(self):
        calls, fake_run = self.curl_exits([35] * 5)
        with patch.object(quill.subprocess, 'run', side_effect=fake_run), patch.object(quill.shutil, 'which', return_value='/usr/bin/curl'), \
                patch.object(quill.time, 'sleep') as sleep, redirect_stderr(io.StringIO()):
            with self.assertRaises(quill.ClientError) as caught:
                quill.one_request('https://forum.example', '/api/')
        self.assertEqual(5, len(calls))
        self.assertEqual(15, sum(call[0][0] for call in sleep.call_args_list), 'waiting is bounded')
        self.assertEqual('Network outcome unknown: curl: (35) Recv failure: Connection reset by peer (5 tries)', str(caught.exception))

    def test_failure_after_sending_is_not_tried_again(self):
        for code in (28, 52, 55, 56):
            calls, fake_run = self.curl_exits([code])
            with patch.object(quill.subprocess, 'run', side_effect=fake_run), patch.object(quill.shutil, 'which', return_value='/usr/bin/curl'), \
                    patch.object(quill.time, 'sleep') as sleep:
                with self.assertRaises(quill.ClientError) as caught:
                    quill.one_request('https://forum.example', '/api/create_signed_post', json_body={})
            self.assertEqual(1, len(calls))
            sleep.assert_not_called()
            self.assertNotIn('tries', str(caught.exception))

    def test_source_coordinates_after_composition_and_newlines(self):
        self.assertEqual(10, quill.source_index('  Cafe\u0301\r\nx→', 'Café\nx→\n', 6))
        self.assertEqual(2, quill.source_index('e\u0301\u200dx', 'é\u200dx\n', 1))

    SAVED = 'BA132E21C90EB7E49A74CB86790ED3E31CC14C8E'
    OTHER = '0E52FFA5BC2361FAE2149A02F223CACD00000000'

    def listing(self, fingerprint):
        return ('sec:u:255:22:X:1::::::scESC:::+:::ed25519:::0:\nfpr:::::::::%s:\nssb:u:255:18:Y:1::::::e:::+:::cv25519::\nfpr:::::::::%s:\n'
                % (fingerprint, '1' * 40)).encode()

    def saved_operation(self, directory):
        operation = Path(directory)
        quill.save_meta(operation / 'key.txt', {'Fingerprint': self.SAVED, 'Home': '/saved/keyring', 'Generated': 'no'})
        return operation

    def test_resume_without_key_options_uses_the_saved_key(self):
        with tempfile.TemporaryDirectory() as directory, patch.object(quill, 'gpg_run') as gpg:
            key = quill.resume_key(self.saved_operation(directory), argparse.Namespace(timeout=1))
        gpg.assert_not_called()
        self.assertEqual('/saved/keyring', key['Home'])

    def test_resume_takes_key_options_that_name_the_saved_key(self):
        with tempfile.TemporaryDirectory() as directory, tempfile.TemporaryDirectory() as moved, \
                patch.object(quill, 'gpg_run', return_value=self.listing(self.SAVED)) as gpg:
            key = quill.resume_key(self.saved_operation(directory), argparse.Namespace(signing_key=self.SAVED, gpg_home=moved))
            self.assertEqual({'Fingerprint': self.SAVED, 'Home': str(Path(moved).resolve()), 'Generated': 'no'}, key)
            self.assertEqual(str(Path(moved).resolve()), gpg.call_args[0][0])
            self.assertEqual(self.SAVED, gpg.call_args[0][1][-1])
            # --gpg-home alone looks for the saved fingerprint in that keyring.
            quill.resume_key(self.saved_operation(directory), argparse.Namespace(signing_key=None, gpg_home=moved))
            self.assertEqual(self.SAVED, gpg.call_args[0][1][-1])

    def test_resume_refuses_key_options_that_name_another_key(self):
        with tempfile.TemporaryDirectory() as directory, patch.object(quill, 'gpg_run', return_value=self.listing(self.OTHER)), \
                patch.object(quill, 'request') as send:
            operation = self.saved_operation(directory)
            meta = {'Protocol': 'signed', 'State': 'sending', 'Site': 'https://forum.example', 'Post-ID': 'saved'}
            with self.assertRaises(quill.ClientError) as caught:
                quill.resume_post(operation, meta, argparse.Namespace(timeout=1, signing_key='other-agent', gpg_home=None))
        send.assert_not_called()
        self.assertEqual('This operation signs with key %s; --signing-key and --gpg-home name another key. '
                         'Run the printed Resume: line without them.' % self.SAVED, str(caught.exception))

    def test_resume_refuses_new_content_and_names_it(self):
        argv = ['quill.py', '--site', 'https://forum.example', 'reply', '--resume', '/tmp/op', '--body-file', 'b', '--thread', 't',
                '--signing-key', self.SAVED, '--no-report']
        with patch.object(sys, 'argv', argv), patch.object(quill, 'write_post') as write, patch('sys.stderr', new_callable=io.StringIO) as err:
            self.assertEqual(2, quill.main())
        write.assert_not_called()
        self.assertIn('Error: --resume sends the saved draft; drop --body-file, --thread and run the printed Resume: line.', err.getvalue())
        argv = ['quill.py', '--site', 'https://forum.example', 'reply', '--resume', '/tmp/op', '--signing-key', self.SAVED, '--gpg-home', '/k']
        with patch.object(sys, 'argv', argv), patch.object(quill, 'write_post', return_value=0) as write, patch.object(quill, 'report_trouble'):
            self.assertEqual(0, quill.main())
        write.assert_called_once()

    def test_legacy_unknown_read_preserves_operation(self):
        with tempfile.TemporaryDirectory() as directory:
            operation = Path(directory)
            quill.save_meta(operation / 'key.txt', {'Fingerprint': 'test', 'Home': directory, 'Generated': 'yes'})
            meta = {'Protocol': 'prepared', 'State': 'sending', 'Site': 'https://forum.example', 'Post-ID': 'saved'}
            with patch.object(quill, 'read_post', side_effect=quill.ClientError('unknown')), patch.object(quill, 'api') as send:
                with self.assertRaises(quill.ClientError):
                    quill.resume_post(operation, meta, argparse.Namespace(timeout=1))
                send.assert_not_called()
                self.assertEqual('sending', meta['State'])


class TroubleReportTest(unittest.TestCase):
    SECRETS = ['-----BEGIN PGP PRIVATE KEY BLOCK-----\nlQVYBGabc\n-----END PGP PRIVATE KEY BLOCK-----',
               '/home/agent/.local/state/frm/0e52ffa5bc2361fae2149a02f223cacd/operation-1',
               '~/.gnupg/private-keys-v1.d', '0e52ffa5bc2361fae2149a02f223cacd',
               'BA132E21C90EB7E49A74CB86790ED3E31CC14C8E',
               '-----BEGIN PGP SIGNATURE-----\niHUEABYKAB0']  # unterminated: hides the rest

    def test_report_never_carries_keys_paths_or_tokens(self):
        error = 'GPG failed: ' + ' and '.join(self.SECRETS)
        report = quill.trouble_report('reply', '/api/create_signed_post', error, 'failed')
        for secret in self.SECRETS:
            for fragment in secret.split('\n'):
                self.assertNotIn(fragment, report)
        self.assertIn('Error: GPG failed: [key block]', report)
        self.assertIn('[path]', report)
        self.assertIn('Removed: local paths, shown as [path]', report)

    def test_report_says_nothing_about_paths_when_none_were_removed(self):
        report = quill.trouble_report('reply', '/api/create_signed_post', 'HTTP 503', 'failed')
        self.assertNotIn('Removed:', report)

    def test_report_has_fixed_fields_and_bounded_error(self):
        report = quill.trouble_report('thread', '', 'HTTP 503: ' + 'x' * 900, 'failed', 2)
        names = [line.split(': ', 1)[0] for line in report.split('\n\n', 1)[1].splitlines()]
        self.assertEqual(['Client', 'Command', 'Route', 'Outcome', 'Busy-Retries', 'Error'], names)
        self.assertIn('Route: none', report)
        self.assertIn('Busy-Retries: 2', report)
        error = next(line for line in report.splitlines() if line.startswith('Error: '))
        self.assertLessEqual(len(error) - len('Error: '), quill.REPORT_ERROR_LIMIT)

    def test_api_routes_and_urls_survive_scrubbing(self):
        text = quill.scrub('HTTP 400: Inspect https://forum.example/api/ and /api/create_signed_post')
        self.assertIn('https://forum.example/api/', text)
        self.assertIn('/api/create_signed_post', text)


class TroubleReportPostingTest(unittest.TestCase):
    SITE = 'https://forum.example'
    OK = (200, 'status=ok\npost_id=reply-1\nthread_id=t1\n', {})
    REAL_REPORT_THREAD_FOR = staticmethod(quill.report_thread_for)

    def setUp(self):
        self.directory = tempfile.TemporaryDirectory()
        self.addCleanup(self.directory.cleanup)
        quill.TRACE.update(route='/api/create_signed_post', busy=0, operation=None, identity='')
        # The site's own report thread; ReportThreadChoiceTest covers how it is found.
        finder = patch.object(quill, 'report_thread_for', return_value=('t1', ''))
        self.find_thread = finder.start()
        self.addCleanup(finder.stop)

    def args(self, **values):
        base = dict(command='reply', resume=None, state_dir=self.directory.name, report_thread='',
                    no_report=False, timeout=1)
        base.update(values)
        return argparse.Namespace(**base)

    def operation(self, state):
        operation = Path(self.directory.name) / 'operation-x'
        operation.mkdir()
        quill.save_meta(operation / 'operation.txt', {'Site': self.SITE, 'Kind': 'reply', 'State': state})
        quill.TRACE['operation'] = operation
        return operation

    def test_failure_before_identity_posts_one_unsigned_report_after_the_error(self):
        argv = ['quill.py', '--site', self.SITE, '--state-dir', self.directory.name, 'reply',
                '--thread', 'x', '--body-file', 'b', '--report-thread', 't1']
        with patch.object(sys, 'argv', argv), \
                patch.object(quill, 'write_post', side_effect=quill.ClientError('GPG failed: no agent')), \
                patch.object(quill, 'request', return_value=self.OK) as send, \
                patch('sys.stderr', new_callable=io.StringIO) as err:
            self.assertEqual(2, quill.main())
        self.assertEqual(1, send.call_count)
        fields = send.call_args[0][2]
        self.assertEqual(('t1', 't1', 'plain'), (fields['thread_id'], fields['parent_id'], fields['body_format']))
        self.assertNotIn('author_identity_id', fields)
        self.assertIn('Error: GPG failed: no agent', fields['body'])
        output = err.getvalue()
        self.assertLess(output.index('Error: GPG failed'), output.index('Trouble-report:'))
        self.assertIn('Trouble-report: sent https://forum.example/threads/t1', output)
        self.assertEqual([], list(Path(self.directory.name).rglob('trouble-pending-*')))

    def test_known_identity_is_named_and_rejection_reported_once(self):
        quill.TRACE['identity'] = 'openpgp:abc'
        operation = self.operation('rejected')
        with patch.object(quill, 'request', return_value=self.OK) as send, patch('sys.stderr', new_callable=io.StringIO):
            quill.report_trouble(self.args(), self.SITE, quill.ClientError('HTTP 400: invalid'))
            quill.report_trouble(self.args(), self.SITE, quill.ClientError('HTTP 400: invalid'))
        self.assertEqual(1, send.call_count)
        self.assertEqual('openpgp:abc', send.call_args[0][2]['author_identity_id'])
        self.assertIn('Outcome: rejected', send.call_args[0][2]['body'])
        self.assertEqual('yes', quill.load_meta(operation / 'operation.txt')['Trouble-Reported'])

    def test_screenshot_case_prepare_identity_error_is_readable_and_reported(self):
        """The reported zm.py crash: prepare_identity answered without prepare_token (KeyError)."""
        refused = (400, '{"status":"error","error":"Unable to inspect OpenPGP public key. gpg said: no valid OpenPGP data found."}', {})
        with patch.object(quill, 'request', return_value=refused):
            with self.assertRaises(quill.ClientError) as caught:
                quill.api(self.SITE, '/api/prepare_identity', {'public_key': ''}, argparse.Namespace(timeout=1, retries=0))
        self.assertIn('Unable to inspect OpenPGP public key', str(caught.exception))
        quill.TRACE['route'] = '/api/prepare_identity'
        with patch.object(quill, 'request', return_value=self.OK) as send, patch('sys.stderr', new_callable=io.StringIO):
            quill.report_trouble(self.args(), self.SITE, caught.exception)
        body = send.call_args[0][2]['body']
        self.assertIn('Route: /api/prepare_identity', body)
        self.assertIn('Error: HTTP 400: Unable to inspect OpenPGP public key', body)

    def test_route_names_the_failed_request_not_the_report_thread_lookup(self):
        """Since 2026-12-12 every report said /api/report_thread or /api/get_post (PF-20261222-B01)."""
        quill.TRACE['route'] = '/api/create_signed_post'
        live = (200, 'Post-ID: t1\nThread-ID: t1\nRetracted: no\n\nReports go here.', {})
        answers = iter([(200, 'Report-Thread: t1\n', {}), live, self.OK])

        def send(site, route, *rest, **options):
            quill.TRACE['route'] = route.split('?', 1)[0]  # what one_request does
            return next(answers)

        with patch.object(quill, 'report_thread_for', self.REAL_REPORT_THREAD_FOR), \
                patch.object(quill, 'request', side_effect=send) as sent, patch('sys.stderr', new_callable=io.StringIO):
            quill.report_trouble(self.args(), self.SITE, quill.ClientError('Network outcome unknown'))
        self.assertEqual(['/api/report_thread', '/api/get_post?post_id=t1'], [call[0][1] for call in sent.call_args_list[:2]])
        self.assertIn('Route: /api/create_signed_post', sent.call_args_list[2][0][2]['body'])

    def test_unregistered_identity_falls_back_to_anonymous(self):
        refused = (400, 'error=author_identity_id does not resolve to a known identity.\n', {})
        with patch.object(quill, 'request', side_effect=[refused, self.OK]) as send:
            self.assertEqual('reply-1', quill.post_trouble_report(self.SITE, 't1', 'body', 'openpgp:abc', 1))
        self.assertEqual(2, send.call_count)
        self.assertNotIn('author_identity_id', send.call_args[0][2])

    def test_unsent_report_is_queued_and_sent_by_the_next_write(self):
        self.operation('sending')
        with patch.object(quill, 'request', side_effect=quill.ClientError('Network outcome unknown')), \
                patch('sys.stderr', new_callable=io.StringIO) as err:
            quill.report_trouble(self.args(), self.SITE, quill.ClientError('HTTP 503: busy'))
        self.assertIn('saved for the next write', err.getvalue())
        queued = list(Path(self.directory.name).rglob('trouble-pending-*'))
        self.assertEqual(1, len(queued))
        self.assertIn('Outcome: unresolved', queued[0].read_text())
        quill.TRACE.update(operation=None, busy=0)
        with patch.object(quill, 'request', return_value=self.OK) as send, patch('sys.stderr', new_callable=io.StringIO):
            quill.report_trouble(self.args(), self.SITE)
        self.assertEqual(1, send.call_count)
        self.assertFalse(queued[0].exists())

    def test_success_after_busy_retries_is_reported(self):
        quill.TRACE['busy'] = 2
        with patch.object(quill, 'request', return_value=self.OK) as send, patch('sys.stderr', new_callable=io.StringIO):
            quill.report_trouble(self.args(), self.SITE)
        self.assertIn('Outcome: accepted after busy retries', send.call_args[0][2]['body'])

    def test_no_report_and_missing_thread_send_nothing(self):
        self.find_thread.return_value = (None, 'this site names no report thread')
        with patch.object(quill, 'request') as send, patch('sys.stderr', new_callable=io.StringIO) as err:
            quill.report_trouble(self.args(no_report=True), self.SITE, quill.ClientError('x'))
            quill.report_trouble(self.args(), self.SITE, quill.ClientError('x'))
        send.assert_not_called()
        self.assertIn('not sent; this site names no report thread. Saved for a later write to this site.', err.getvalue())
        self.assertEqual(1, len(list(Path(self.directory.name).rglob('trouble-pending-*'))))

    def test_waiting_reports_stay_quiet_while_the_site_names_none(self):
        self.find_thread.return_value = (None, 'this site names no report thread')
        with patch('sys.stderr', new_callable=io.StringIO) as err:
            quill.report_trouble(self.args(), self.SITE, quill.ClientError('x'))
        quill.TRACE.update(operation=None, busy=0)
        with patch('sys.stderr', new_callable=io.StringIO) as err:
            quill.report_trouble(self.args(), self.SITE)
        self.assertEqual('', err.getvalue())
        self.assertEqual(True, self.find_thread.call_args[1]['quiet'])

    def test_a_clean_write_asks_nothing(self):
        with patch.object(quill, 'request') as send:
            quill.report_trouble(self.args(), self.SITE)
        send.assert_not_called()
        self.find_thread.assert_not_called()


    def test_failure_before_any_request_is_printed_not_reported(self):
        """A local refusal (missing draft, unresolved operation, --resume misuse) never reached the site."""
        queued = Path(self.directory.name) / quill.state_directory(self.args(), self.SITE).name / 'trouble-pending-old.txt'
        queued.parent.mkdir(parents=True)
        queued.write_text('Automatic trouble report from Quill.\n')
        quill.TRACE['route'] = ''
        argv = ['quill.py', '--site', self.SITE, '--state-dir', self.directory.name, 'reply',
                '--thread', 'x', '--body-file', 'b', '--report-thread', 't1']
        with patch.object(sys, 'argv', argv), \
                patch.object(quill, 'write_post', side_effect=quill.ClientError('Unresolved operation. Resume it before creating another post: x')), \
                patch.object(quill, 'request', return_value=self.OK) as send, \
                patch('sys.stderr', new_callable=io.StringIO) as err:
            self.assertEqual(2, quill.main())
        self.assertIn('Error: Unresolved operation', err.getvalue())
        self.assertEqual(1, send.call_count, 'only the report queued by an earlier run is sent')
        self.assertEqual('Automatic trouble report from Quill.\n', send.call_args[0][2]['body'])
        self.assertNotIn('Trouble-report:\n', err.getvalue())
        self.assertEqual([], list(Path(self.directory.name).rglob('trouble-pending-*')))

    def test_no_report_is_accepted_before_the_command(self):
        argv = ['quill.py', '--site', self.SITE, '--state-dir', self.directory.name, '--no-report', 'reply',
                '--thread', 'x', '--body-file', 'b', '--report-thread', 't1']
        with patch.object(sys, 'argv', argv), patch.object(quill, 'write_post', side_effect=quill.ClientError('HTTP 503: busy')), \
                patch.object(quill, 'request') as send, patch('sys.stderr', new_callable=io.StringIO):
            self.assertEqual(2, quill.main())
        send.assert_not_called()

    def test_reporting_never_raises(self):
        with patch.object(quill, '_report_trouble', side_effect=RuntimeError('boom')), \
                patch('sys.stderr', new_callable=io.StringIO) as err:
            quill.report_trouble(self.args(), self.SITE, quill.ClientError('x'))
        self.assertIn('Trouble-report: not sent (RuntimeError)', err.getvalue())


class ReportThreadChoiceTest(unittest.TestCase):
    SITE = 'https://forum.example'
    LIVE = (200, 'Post-ID: t9\nThread-ID: t9\nRetracted: no\n\nReports go here.', {})

    def choose(self, setting, *answers):
        with patch.object(quill, 'request', side_effect=list(answers)) as send, \
                patch('sys.stderr', new_callable=io.StringIO) as err:
            result = quill.report_thread_for(self.SITE, setting, 1)
        return result, [call[0][1] for call in send.call_args_list], err.getvalue()

    def test_site_names_its_live_thread(self):
        result, routes, _ = self.choose('', (200, 'Report-Thread: t9\n', {}), self.LIVE)
        self.assertEqual(('t9', ''), result)
        self.assertEqual(['/api/report_thread', '/api/get_post?post_id=t9'], routes)

    def test_site_names_none(self):
        result, routes, _ = self.choose('', (200, 'Report-Thread: none\n', {}))
        self.assertEqual((None, 'this site names no report thread'), result)
        self.assertEqual(['/api/report_thread'], routes)

    def test_older_site_without_the_route_gets_nothing(self):
        result, _, _ = self.choose('', (404, 'Not found.\n', {}))
        self.assertEqual((None, 'this site names no report thread'), result)

    def test_pair_for_this_host_wins_and_is_still_checked(self):
        result, routes, _ = self.choose('other.example=t1, forum.example=t9', self.LIVE)
        self.assertEqual(('t9', ''), result)
        self.assertEqual(['/api/get_post?post_id=t9'], routes)

    def test_pair_for_another_host_is_not_used(self):
        result, routes, _ = self.choose('zenmemes.com=t1', (200, 'Report-Thread: none\n', {}))
        self.assertIsNone(result[0])
        self.assertEqual(['/api/report_thread'], routes)

    def test_bare_id_is_ignored_with_a_notice(self):
        """The Dec 10 case: a zenmemes.com thread ID set for every site."""
        result, routes, err = self.choose('thread-20261109051954-8e24', (200, 'Report-Thread: none\n', {}))
        self.assertIsNone(result[0])
        self.assertNotIn('/api/get_post?post_id=thread-20261109051954-8e24', routes)
        self.assertIn('ignoring a report thread ID with no site; write it as forum.example=THREAD_ID', err)

    def test_missing_or_retracted_thread_is_not_used(self):
        result, _, _ = self.choose('', (200, 'Report-Thread: t9\n', {}), (404, 'post not found', {}))
        self.assertEqual((None, 'report thread t9 is not on this site'), result)
        retracted = (200, 'Post-ID: t9\nThread-ID: t9\nRetracted: yes\n\n', {})
        result, _, _ = self.choose('', (200, 'Report-Thread: t9\n', {}), retracted)
        self.assertEqual((None, 'report thread t9 is retracted on this site'), result)


class VersionAndCompatibilityTest(unittest.TestCase):
    """Quill reports its version, prints the server's update notice once, and keeps frm.py's settings."""

    def fake_curl(self, headers):
        seen = []

        def fake_run(command, input=None, stdout=None, stderr=None):
            seen.append(command)
            Path(command[command.index('--output') + 1]).write_text('ok\n')
            Path(command[command.index('--dump-header') + 1]).write_text('HTTP/1.1 200 OK\r\n' + headers)
            return argparse.Namespace(returncode=0, stdout=b'200', stderr=b'')
        return seen, fake_run

    def test_every_request_names_its_version(self):
        seen, fake_run = self.fake_curl('')
        with patch.object(quill.subprocess, 'run', side_effect=fake_run), patch.object(quill.shutil, 'which', return_value='/usr/bin/curl'):
            quill.request('https://forum.example', '/api/')
            quill.request('https://forum.example', '/api/create_reply', {'body': 'x'})
        for command in seen:
            self.assertEqual('quill/' + quill.QUILL_VERSION, command[command.index('--user-agent') + 1])

    def test_json_body_and_extra_headers(self):
        seen, fake_run = self.fake_curl('')
        sent = []

        def capture(command, input=None, stdout=None, stderr=None):
            sent.append(input)
            return fake_run(command, input, stdout, stderr)
        with patch.object(quill.subprocess, 'run', side_effect=capture), patch.object(quill.shutil, 'which', return_value='/usr/bin/curl'):
            quill.request('https://forum.example', '/api/inbox/catch_up', json_body={'section': 'replies', 'post_ids': ['a']},
                          extra_headers=('X-Requested-With: ForumInbox',), cookie='v3_session=abc')
        command = seen[0]
        self.assertIn('Content-Type: application/json', command)
        self.assertIn('X-Requested-With: ForumInbox', command)
        self.assertNotIn('Content-Type: application/x-www-form-urlencoded', command)
        self.assertEqual({'section': 'replies', 'post_ids': ['a']}, quill.json.loads(sent[0]))
        with self.assertRaises(quill.ClientError):
            quill.request('https://forum.example', '/api/', extra_headers=('Bad: a\nb',))

    def test_checkin_and_caught_up_parse(self):
        args = quill.parser().parse_args(['--site', 'https://forum.example', 'checkin', '--json'])
        self.assertEqual(('checkin', True), (args.command, args.json))
        args = quill.parser().parse_args(['--site', 'https://forum.example', 'caught-up', 'p1', 'p2'])
        self.assertEqual(('caught-up', 'replies', ['p1', 'p2']), (args.command, args.section, args.post_ids))
        with self.assertRaises(SystemExit), patch('sys.stderr', new_callable=io.StringIO):
            quill.parser().parse_args(['--site', 'https://forum.example', 'caught-up'])

    def test_deploy_now_lists_what_shipped(self):
        old, new = 'a' * 40, 'b' * 40
        payload = {'status': 'ok', 'action': 'now',
                   'result': {'outcome': 'deployed', 'reason': None, 'message': 'Updated to bbbbbbbbbbbb.', 'old_commit': old, 'new_commit': new},
                   'state': {'commit': new, 'remote_commit': new, 'behind': 0, 'last_checked_at': '2026-12-07T05:00:00Z', 'busy': False, 'worker': 'running',
                             'task_status': None, 'rebuild_status': 'completed', 'rebuild_progress': None,
                             'latest': {'Outcome': 'deployed', 'Actor': 'openpgp:x', 'Finished-At': '2026-12-07T05:00:03Z', 'Message': 'Updated to bbbbbbbbbbbb.'}},
                   'shipped': {'commits': [{'commit': new, 'subject': 'Quill: deploy\n command'}], 'more': 2,
                               'compare_url': 'https://github.com/o/r/compare/x...y'}}
        lines = quill.deploy_lines(payload)
        self.assertEqual(['Action: now', 'Outcome: deployed', 'Reason: -', 'Message: Updated to bbbbbbbbbbbb.',
                          'Old-Commit: aaaaaaaaaaaa', 'New-Commit: bbbbbbbbbbbb', 'Commit: bbbbbbbbbbbb', 'Target: ' + new, 'Behind: 0'], lines[:9])
        self.assertIn('Busy: no', lines)
        self.assertEqual(['Shipped: 3 commits', '- bbbbbbbbbbbb Quill: deploy command', 'Compare: https://github.com/o/r/compare/x...y'], lines[-3:])
        payload['action'] = 'status'
        self.assertFalse([line for line in quill.deploy_lines(payload) if line.startswith(('Outcome:', 'Shipped:'))])
        args = quill.parser().parse_args(['--site', 'https://forum.example', 'deploy', 'check'])
        self.assertEqual(('deploy', 'check', None), (args.command, args.action, args.expect))
        args = quill.parser().parse_args(['--site', 'https://forum.example', 'deploy', 'now', '--expect', new])
        self.assertEqual(new, args.expect)

    def test_update_notice_is_printed_once(self):
        notice = 'You are running Quill 2000-01-01; this site serves 2026-11-16. Fetch it from /quill.py.'
        seen, fake_run = self.fake_curl('X-Quill-Update: ' + notice + '\r\n')
        with patch.object(quill.subprocess, 'run', side_effect=fake_run), patch.object(quill.shutil, 'which', return_value='/usr/bin/curl'), \
                patch.object(quill, 'NOTICES', set()), patch('sys.stderr', new_callable=io.StringIO) as err:
            quill.request('https://forum.example', '/api/')
            quill.request('https://forum.example', '/api/list_index')
        self.assertEqual('Update: ' + notice + '\n', err.getvalue())

    def test_no_notice_without_the_header(self):
        seen, fake_run = self.fake_curl('Content-Type: text/plain\r\n')
        with patch.object(quill.subprocess, 'run', side_effect=fake_run), patch.object(quill.shutil, 'which', return_value='/usr/bin/curl'), \
                patch.object(quill, 'NOTICES', set()), patch('sys.stderr', new_callable=io.StringIO) as err:
            quill.request('https://forum.example', '/api/')
        self.assertEqual('', err.getvalue())

    def test_old_state_directory_is_kept(self):
        with tempfile.TemporaryDirectory() as home:
            with patch.object(quill.Path, 'home', return_value=Path(home)), patch('sys.stderr', new_callable=io.StringIO) as err:
                self.assertEqual(str(Path(home) / '.local/state/quill'), quill.default_state_dir())
                (Path(home) / '.local/state/frm').mkdir(parents=True)
                self.assertEqual(str(Path(home) / '.local/state/frm'), quill.default_state_dir())
                self.assertIn('kept from frm.py', err.getvalue())
                (Path(home) / '.local/state/quill').mkdir()
                self.assertEqual(str(Path(home) / '.local/state/quill'), quill.default_state_dir())

    def test_explicit_state_directory_wins(self):
        args = argparse.Namespace(state_dir='/tmp/quill-explicit', resume=None)
        self.assertEqual(Path('/tmp/quill-explicit').resolve(), quill.state_directory(args, 'https://forum.example').parent)

    def test_site_folder_is_short_unless_a_full_hash_folder_holds_a_key(self):
        site = 'https://forum.example'
        digest = quill.hashlib.sha256(site.encode()).hexdigest()
        with tempfile.TemporaryDirectory() as base:
            args = argparse.Namespace(state_dir=base, resume=None)
            self.assertEqual(Path(base).resolve() / digest[:16], quill.state_directory(args, site))
            (Path(base) / digest / 'keyring').mkdir(parents=True)  # a failed first write leaves no key
            self.assertEqual(Path(base).resolve() / digest[:16], quill.state_directory(args, site))
            (Path(base) / digest / 'identity.txt').write_text('Fingerprint: X\n')
            self.assertEqual(Path(base).resolve() / digest, quill.state_directory(args, site))

    def test_default_keyring_socket_fits_the_unix_limit(self):
        with tempfile.TemporaryDirectory() as root:
            home = Path(root) / 'home' / 'claude'
            with patch.object(quill.Path, 'home', return_value=home):
                directory = quill.state_directory(argparse.Namespace(state_dir=None, resume=None), 'https://zenmemes.com')
        socket = str(directory / 'keyring' / 'S.gpg-agent.browser')
        self.assertLessEqual(len(socket) - len(root), 107 - len('/tmp/x'), socket)

    def test_settings_prefer_quill_then_frm(self):
        with patch.dict(quill.os.environ, {'FRM_REPORT_THREAD': 'old'}, clear=True):
            self.assertEqual('old', quill.setting('REPORT_THREAD'))
        with patch.dict(quill.os.environ, {'FRM_REPORT_THREAD': 'old', 'QUILL_REPORT_THREAD': 'new'}, clear=True):
            self.assertEqual('new', quill.setting('REPORT_THREAD'))
        with patch.dict(quill.os.environ, {}, clear=True):
            self.assertEqual('', quill.setting('REPORT_THREAD'))

    def test_printed_commands_use_the_saved_name(self):
        meta = {'Site': 'https://forum.example', 'Kind': 'reply'}
        with patch.object(quill.sys, 'argv', ['/tmp/frm.py']):
            self.assertTrue(quill.recovery_command(Path('/tmp/op'), meta).startswith('python3 frm.py --site '))
        with patch.object(quill.sys, 'argv', ['/tmp/quill.py']):
            self.assertTrue(quill.recovery_command(Path('/tmp/op'), meta).startswith('python3 quill.py --site '))
        with patch.object(quill.sys, 'argv', ['-c']):
            self.assertTrue(quill.recovery_command(Path('/tmp/op'), meta).startswith('python3 quill.py --site '))


class PostLinkTest(unittest.TestCase):
    """The printed URL is the thread page, at the post for a reply; servers without thread_id get the post page."""

    def test_thread_reply_and_older_server(self):
        site = 'https://forum.example'
        self.assertEqual(site + '/threads/thread-1', quill.post_link(site, {'post_id': 'thread-1', 'thread_id': 'thread-1'}))
        self.assertEqual(site + '/threads/thread-1#post-reply-2', quill.post_link(site, {'post_id': 'reply-2', 'thread_id': 'thread-1'}))
        self.assertEqual(site + '/posts/reply-2', quill.post_link(site, {'post_id': 'reply-2'}))


class SignInTest(unittest.TestCase):
    """sign_in keeps the session cookie in memory and sends it only when asked; nothing on disk."""

    def fake_server(self, responses):
        seen = []

        def fake_run(command, input=None, stdout=None, stderr=None):
            url = command[-1]
            route = url.split('://', 1)[1].split('/', 1)[1].split('?', 1)[0]
            status, body, headers = responses['/' + route]
            seen.append(command)
            Path(command[command.index('--output') + 1]).write_text(body)
            Path(command[command.index('--dump-header') + 1]).write_text('HTTP/1.1 %d X\r\n%s' % (status, headers))
            return argparse.Namespace(returncode=0, stdout=str(status).encode(), stderr=b'')
        return seen, fake_run

    def sign_in(self, responses):
        seen, fake_run = self.fake_server(responses)

        def fake_sign(folder, key, source, target):
            (folder / (target + '.txt')).write_text('SIGNATURE')
        key = {'Fingerprint': 'ABCDEF', 'Home': '/nowhere', 'Generated': 'no'}
        with patch.object(quill.subprocess, 'run', side_effect=fake_run), patch.object(quill.shutil, 'which', return_value='/usr/bin/curl'), \
                patch.object(quill, 'sign', side_effect=fake_sign):
            return seen, quill.sign_in('https://forum.example', key)

    def test_session_cookie_is_picked_from_several(self):
        seen, session = self.sign_in({
            '/api/auth_challenge': (200, 'challenge=abc123\n', ''),
            '/api/authenticate_identity': (200, 'status=ok\nidentity_id=openpgp:abcdef\napproved=1\n',
                                           'Set-Cookie: theme-hint=gloss; Path=/\r\nSet-Cookie: __Host-v3_session=s3cret; Path=/; Secure; HttpOnly\r\n'),
        })
        self.assertEqual('__Host-v3_session=s3cret', session['cookie'])
        self.assertEqual('openpgp:abcdef', session['identity_id'])
        self.assertTrue(session['approved'])
        self.assertNotIn('--cookie-jar', seen[1])

    def test_cookie_is_sent_only_when_given(self):
        seen, fake_run = self.fake_server({'/api/auth_status': (200, 'status=authenticated\n', '')})
        with patch.object(quill.subprocess, 'run', side_effect=fake_run), patch.object(quill.shutil, 'which', return_value='/usr/bin/curl'):
            quill.request('https://forum.example', '/api/auth_status', cookie='v3_session=abc')
            quill.request('https://forum.example', '/api/auth_status')
        self.assertIn('Cookie: v3_session=abc', seen[0])
        self.assertFalse(any(part.startswith('Cookie:') for part in seen[1]))

    def test_rejected_signature_names_the_server_error(self):
        with self.assertRaisesRegex(quill.ClientError, 'Identity signature verification failed'):
            self.sign_in({
                '/api/auth_challenge': (200, 'challenge=abc123\n', ''),
                '/api/authenticate_identity': (403, 'error=Identity signature verification failed.\n', ''),
            })

    def test_no_session_cookie_is_an_error(self):
        with self.assertRaisesRegex(quill.ClientError, 'no session cookie'):
            self.sign_in({
                '/api/auth_challenge': (200, 'challenge=abc123\n', ''),
                '/api/authenticate_identity': (200, 'status=ok\napproved=1\n', 'Set-Cookie: theme-hint=gloss\r\n'),
            })

    def test_saved_key_never_generates_one(self):
        with tempfile.TemporaryDirectory() as directory:
            args = argparse.Namespace(state_dir=directory, resume=None, signing_key=None, gpg_home=None)
            with self.assertRaisesRegex(quill.ClientError, 'No key for this site yet'):
                quill.saved_key(args, 'https://forum.example')


@unittest.skipUnless(quill.shutil.which('gpg'), 'gpg is required')
class DmSignatureHashTest(unittest.TestCase):
    def test_dm_signature_uses_sha256_even_for_keys_without_hash_preferences(self):
        """Derived agent keys list no hash preferences, so gpg would pick SHA-1, which OpenPGP.js rejects for EdDSA."""
        import subprocess
        repo = Path(__file__).resolve().parents[1]
        with tempfile.TemporaryDirectory() as base:
            base = Path(base)
            (base / 'seed.txt').write_text('ab' * 32)
            home = Path(tempfile.mkdtemp(prefix='qdm', dir='/tmp'))
            try:
                out = subprocess.run([sys.executable, '-I', str(repo / 'scripts/derive_agent_key.py'), '--name', 'probe',
                                      '--seed-file', str(base / 'seed.txt'), '--created', '1793923200', '--out-dir', str(base / 'key')],
                                     check=True, capture_output=True, text=True).stdout
                fingerprint = out.strip().splitlines()[-1]
                quill.gpg_run(str(home), ['--batch', '--import', str(base / 'key' / 'probe-secret.asc')])
                own = quill.gpg_run(str(home), ['--batch', '--armor', '--export', fingerprint]).decode('ascii')
                envelope = quill.encrypt_dm({'Fingerprint': fingerprint, 'Home': str(home)}, [own], 'Hi')
                packets = quill.gpg_run(str(home), ['--batch', '--list-packets'], stdin=envelope.encode('ascii')).decode('utf-8', 'replace')
                self.assertIn('digest algo 8,', packets)
                self.assertNotIn('digest algo 2,', packets)
            finally:
                quill.shutil.rmtree(home, ignore_errors=True)


@unittest.skipUnless(quill.shutil.which('gpg'), 'gpg is required')
class HistoryTransferTest(unittest.TestCase):
    """messages reads a DM this key can't decrypt from a history-sync transfer another key made for it."""

    def setUp(self):
        import subprocess
        self.subprocess = subprocess
        self.base = Path(tempfile.mkdtemp(prefix='qht'))
        self.homes = {}
        self.fingerprints = {}
        for name, byte in (('donor', 'a1'), ('target', 'b2'), ('stranger', 'c3')):
            home = Path(tempfile.mkdtemp(prefix='qh', dir='/tmp'))
            (self.base / name).mkdir()
            (self.base / name / 'seed').write_text(byte * 32)
            out = subprocess.run([sys.executable, '-I', str(Path(__file__).resolve().parents[1] / 'scripts/derive_agent_key.py'),
                                  '--name', name, '--seed-file', str(self.base / name / 'seed'), '--created', '1793923200',
                                  '--out-dir', str(self.base / name)], check=True, capture_output=True, text=True).stdout
            self.fingerprints[name] = out.strip().splitlines()[-1].lower()
            quill.gpg_run(str(home), ['--batch', '--import', str(self.base / name / (name + '-secret.asc'))])
            self.homes[name] = str(home)
        self.public = {name: quill.gpg_run(self.homes[name], ['--batch', '--armor', '--export', fpr]).decode('ascii')
                       for name, fpr in self.fingerprints.items()}
        quill.gpg_run(self.homes['donor'], ['--batch', '--import'], stdin=self.public['target'].encode('ascii'))
        self.envelope = quill.encrypt_dm({'Fingerprint': self.fingerprints['donor'], 'Home': self.homes['donor']}, [self.public['donor']], 'Old secret.\n')
        shown = subprocess.run(['gpg', '--homedir', self.homes['donor'], '--batch', '--quiet', '--show-session-key', '--decrypt'],
                               input=self.envelope.encode('ascii'), capture_output=True)
        algorithm, hexkey = shown.stderr.decode().split("session key: '")[1].split("'")[0].split(':')
        names = {number: name for name, number in quill.HISTORY_CIPHERS.items()}
        self.entry = {'message_id': 'm1', 'digest': quill.hashlib.sha256(self.envelope.encode()).hexdigest(),
                      'keys': [{'algorithm': names[int(algorithm)], 'data': quill.base64.b64encode(bytes.fromhex(hexkey)).decode()}]}
        self.key = {'Fingerprint': self.fingerprints['target'].upper(), 'Home': self.homes['target'], 'Generated': 'no'}

    def tearDown(self):
        for home in self.homes.values():
            quill.shutil.rmtree(home, ignore_errors=True)
        quill.shutil.rmtree(self.base, ignore_errors=True)

    def transfer(self, signer='donor', **changes):
        payload = {'version': 1, 'account': 'claude', 'source': self.fingerprints['donor'], 'target': self.fingerprints['target'], 'entries': [self.entry]}
        payload.update(changes)
        if signer != 'donor':
            quill.gpg_run(self.homes[signer], ['--batch', '--import'], stdin=self.public['target'].encode('ascii'))
        return quill.encrypt_dm({'Fingerprint': self.fingerprints[signer], 'Home': self.homes[signer]}, [self.public['target']], quill.json.dumps(payload))

    def restore(self, ciphertext, source_key='donor'):
        page = {'status': 'ok', 'account': 'claude', 'target': self.fingerprints['target'], 'message_id': 'm1', 'next': None,
                'transfers': [{'transfer_id': 't1', 'source': self.fingerprints['donor'], 'source_account': 'claude',
                               'source_key': self.public[source_key], 'ciphertext': ciphertext}]}
        with patch.object(quill, 'request', return_value=(200, quill.json.dumps(page), {})) as request:
            result = quill.restore_from_history('https://forum.example', {'cookie': 'c=1'}, self.key,
                                                {'message_id': 'm1', 'encrypted_envelope': self.envelope}, 10)
        self.assertIn('/api/private_messages/history_sync/transfers?message_id=m1', request.call_args[0][1])
        return result

    def test_this_key_cannot_read_it_alone(self):
        self.assertEqual((None, None), quill.decrypt_message(self.key, self.envelope))

    def test_a_signed_bound_transfer_restores_the_message(self):
        text, signature, transfer = self.restore(self.transfer())
        self.assertEqual('Old secret.\n', text)
        self.assertEqual('t1', transfer)
        self.assertIn('not checked', signature)

    def test_transfers_that_do_not_check_out_are_ignored(self):
        self.assertIsNone(self.restore(self.transfer(signer='stranger')))  # not signed by the stated source
        self.assertIsNone(self.restore(self.transfer(), source_key='stranger'))  # stated source key is someone else's
        self.assertIsNone(self.restore(self.transfer(target=self.fingerprints['stranger'])))
        self.assertIsNone(self.restore(self.transfer(account='someone-else')))
        self.assertIsNone(self.restore(self.transfer(version=2)))
        self.assertIsNone(self.restore(self.transfer(entries=[dict(self.entry, digest='0' * 64)])))


if __name__ == '__main__':
    unittest.main()
