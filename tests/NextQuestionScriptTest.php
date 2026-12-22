<?php
declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

use ForumRewrite\Application;

/**
 * scripts/next_question.py: every run must pick the same research question, and a run that
 * can't read the site must pick none. The script runs for real; only its one HTTP call is
 * replaced, by answers read from a file.
 */
final class NextQuestionScriptTest
{
    private const SITE = 'https://site.example';
    private const RUNNER = 'openpgp:aaaa';
    private const MEMBER = 'openpgp:bbbb';
    private const PENDING = 'openpgp:cccc';
    private const NOW = '2026-12-22T12:00:00Z';

    public function testMostLikesFirstThenTheGradeThenTheOldest(): void
    {
        [$code, $out] = $this->run([
            'old' => $this->thread('old', 1, '2026-12-01T00:00:00Z'),
            'liked' => $this->thread('liked', 3, '2026-12-20T00:00:00Z', [[self::RUNNER, 'Grade: 0.40. Actionable 0.4']]),
            'graded' => $this->thread('graded', 1, '2026-12-10T00:00:00Z', [[self::RUNNER, 'Grade: 0.70. Actionable 0.9']]),
            'older-ungraded' => $this->thread('older-ungraded', 1, '2026-11-30T00:00:00Z', [[self::MEMBER, 'Grade: 1.0, my own view']]),
        ]);

        assertSame(0, $code, $out);
        assertSame(['liked', 'graded', 'older-ungraded', 'old'], $this->ids($out));
        assertStringContains("Next: liked\n", $out);
        assertStringContains("Thread-ID: graded\nURL: https://site.example/threads/graded\nState: open\nLikes: 1\nGrade: 0.70\n", $out);
        // Someone else's numbers are their opinion, not the queue's grade.
        assertStringContains("Thread-ID: older-ungraded\nURL: https://site.example/threads/older-ungraded\nState: open\nLikes: 1\nGrade: none\n", $out);
    }

    public function testAnsweredAndRetractedQuestionsAreLeftOut(): void
    {
        [, $out] = $this->run([
            'answered' => $this->thread('answered', 9, '2026-12-01T00:00:00Z', [[self::RUNNER, '**Answer: B.** Proof. #discovery']]),
            'inconclusive' => $this->thread('inconclusive', 8, '2026-12-01T00:00:00Z', [[self::MEMBER, 'Still open. #ai #discovery']]),
            'gone' => $this->thread('gone', 7, '2026-12-01T00:00:00Z', [], 'yes'),
            // A guest's tag, a mention in a sentence and a longer tag don't answer anything.
            'not-answered' => $this->thread('not-answered', 1, '2026-12-01T00:00:00Z', [
                ['', '#discovery'], [self::PENDING, '#discovery'], [self::RUNNER, 'It will end in #discovery when done.'], [self::MEMBER, '#discovery-ideas'],
            ]),
        ]);

        assertSame(['not-answered'], $this->ids($out));
        assertStringContains("Open: 1\n", $out);
    }

    public function testAStartedQuestionIsHeldForTwoHoursThenPickedUpAgain(): void
    {
        [, $out] = $this->run([
            'held' => $this->thread('held', 5, '2026-12-01T00:00:00Z', [[self::RUNNER, 'Started: 2026-12-22T10:01Z. Reading nine sets of terms.']]),
            'lapsed' => $this->thread('lapsed', 4, '2026-12-01T00:00:00Z', [[self::RUNNER, 'Started: 2026-12-22T09:59:00Z']]),
            'stopped' => $this->thread('stopped', 3, '2026-12-01T00:00:00Z', [[self::RUNNER, 'Started: 2026-12-22T11:30Z'], [self::RUNNER, 'Stopped: the site answered 429.']]),
            'someone-else' => $this->thread('someone-else', 2, '2026-12-01T00:00:00Z', [[self::MEMBER, 'Started: 2026-12-22T11:30Z']]),
        ]);

        assertStringContains("Next: lapsed\n", $out);
        foreach (['held' => 'started', 'lapsed' => 'unfinished', 'stopped' => 'unfinished', 'someone-else' => 'open'] as $id => $state) {
            assertStringContains("/threads/{$id}\nState: {$state}\n", $out);
        }
    }

    public function testASkippedQuestionStaysListedButIsNeverPicked(): void
    {
        [, $out] = $this->run([
            'skipped' => $this->thread('skipped', 9, '2026-12-01T00:00:00Z', [[self::RUNNER, 'Started: 2026-12-22T09:00Z'], [self::RUNNER, 'Skipped: it needs a paid account.']]),
            'next' => $this->thread('next', 0, '2026-12-02T00:00:00Z', [[self::MEMBER, 'Skipped: not mine to say']]),
        ]);

        assertStringContains("Next: next\nOpen: 1\n", $out);
        assertStringContains("/threads/skipped\nState: skipped\n", $out);
    }

    public function testAGuestsQuestionWaitsForAMembersLike(): void
    {
        [, $out] = $this->run([
            'guest' => $this->thread('guest', 0, '2026-12-01T00:00:00Z', [], 'no', ''),
            'pending' => $this->thread('pending', 0, '2026-12-02T00:00:00Z', [], 'no', self::PENDING),
            'member' => $this->thread('member', 0, '2026-12-03T00:00:00Z'),
            'liked-guest' => $this->thread('liked-guest', 1, '2026-12-04T00:00:00Z', [], 'no', ''),
        ]);

        assertStringContains("Next: liked-guest\n", $out);
        foreach (['guest' => 'waiting', 'pending' => 'waiting', 'member' => 'open', 'liked-guest' => 'open'] as $id => $state) {
            assertStringContains("/threads/{$id}\nState: {$state}\n", $out);
        }
    }

    public function testItCountsTheRunnersOwnQuestionsOfTheLastDay(): void
    {
        [, $out] = $this->run([
            'mine-today' => $this->thread('mine-today', 0, '2026-12-22T01:00:00Z', [[self::RUNNER, 'Done. #discovery']], 'no', self::RUNNER),
            'mine-before' => $this->thread('mine-before', 0, '2026-12-20T01:00:00Z', [], 'no', self::RUNNER),
            'theirs' => $this->thread('theirs', 0, '2026-12-22T01:00:00Z'),
        ]);

        assertStringContains("Asked-By-You-Last-24h: 1\n", $out);
    }

    public function testADroppedConnectionAndABusyHostAreTriedAgain(): void
    {
        $thread = $this->thread('one', 1, '2026-12-01T00:00:00Z');
        [$code, $out, $err] = $this->run(['one' => $thread], [
            '/tags/nextdiscovery' => [[0, 'Connection reset by peer'], [429, ''], [200, $this->tagPage(['one'])]],
        ]);
        assertSame(0, $code, $err);
        assertStringContains("Next: one\n", $out);
        assertStringContains('Connection reset by peer', $err);
        assertStringContains('HTTP 429', $err);
    }

    public function testASiteThatStaysUnreachableGivesNoQuestionAtAll(): void
    {
        // The second thread never loads: a partial list could pick the wrong question.
        [$code, $out, $err] = $this->run(['one' => $this->thread('one', 1, '2026-12-01T00:00:00Z'), 'two' => $this->thread('two', 2, '2026-12-01T00:00:00Z')], [
            '/api/get_thread?include_authors=1&thread_id=two' => array_fill(0, 4, [429, '']),
        ]);
        assertSame(3, $code);
        assertSame('', $out);
        assertStringContains('pick nothing this run', $err);

        [$code, $out] = $this->run([], ['/tags/nextdiscovery' => [[200, '<h1>#nextdiscovery</h1><article class="card thread-card">new markup</article>']]]);
        assertSame([3, ''], [$code, $out], 'A changed page is an error, not an empty list.');
    }

    public function testNoQuestionsYetIsNotAnError(): void
    {
        [$code, $out] = $this->run([], ['/tags/nextdiscovery' => [[404, '']]]);
        assertSame([0, "Next: none\nOpen: 0\nAsked-By-You-Last-24h: 0\n"], [$code, $out]);
    }

    /** The pages this script reads, as the site really writes them. */
    public function testItReadsTheSitesOwnPages(): void
    {
        $repository = sys_get_temp_dir() . '/forum-next-question-' . bin2hex(random_bytes(6));
        mkdir($repository . '/records/posts', 0777, true);
        foreach (['records', '.'] as $part) {
            foreach (glob(__DIR__ . '/fixtures/parity_minimal_v1/' . $part . '/*') ?: [] as $path) {
                exec('cp -r ' . escapeshellarg($path) . ' ' . escapeshellarg($repository . '/' . $part . '/'));
            }
        }
        file_put_contents($repository . '/records/posts/question-1.txt', "Post-ID: question-1\nCreated-At: 2026-12-01T00:00:00Z\nBoard-Tags: nextdiscovery\nSubject: Which one & why?\n\nA. One\nB. Two\n");
        file_put_contents($repository . '/records/posts/question-1-reply.txt', "Post-ID: question-1-reply\nCreated-At: 2026-12-02T00:00:00Z\nBoard-Tags: general\nThread-ID: question-1\nParent-ID: question-1\n\nA guest's thought.\n\n#discovery\n");
        exec('cd ' . escapeshellarg($repository) . ' && git init -q && git add . && git -c user.name=t -c user.email=t@example.invalid commit -q -m t');
        putenv('FORUM_SITE_ID=zenmemes');
        try {
            $application = new Application(dirname(__DIR__), $repository, $repository . '.sqlite3');
            $page = $this->render($application, '/tags/nextdiscovery');
            $thread = $this->render($application, '/api/get_thread?include_authors=1&thread_id=question-1');
        } finally {
            putenv('FORUM_SITE_ID');
        }
        [$code, $out, $err] = $this->run([], [
            '/tags/nextdiscovery' => [[200, $page]],
            '/api/get_thread?include_authors=1&thread_id=question-1' => [[200, $thread]],
        ]);

        assertSame(0, $code, $err);
        assertStringContains("Question: Which one & why?\nThread-ID: question-1\n", $out);
        assertStringContains("State: waiting\nLikes: 0\nGrade: none\nAsked: 2026-12-01T00:00:00Z\n", $out);
    }

    /** @param list<array{string, string}> $replies author identity ('' is a guest) and body */
    private function thread(string $id, int $likes, string $asked, array $replies = [], string $retracted = 'no', string $asker = self::MEMBER): string
    {
        $text = "Thread-ID: {$id}\nCreated-At: {$asked}\nLast-Activity-At: {$asked}\nSubject: Title {$id}\nReply-Count: " . count($replies)
            . "\nScore-Total: {$likes}\nLabels: nextdiscovery\nRetracted: {$retracted}\n\n";
        foreach (array_merge([[$asker, 'A. One B. Two #nextdiscovery']], $replies) as $index => [$author, $body]) {
            $post = $index === 0 ? $id : $id . '-' . $index;
            $text .= "Post-ID: {$post}\nAuthor: someone\n" . ($author === '' ? '' : "Author-Identity-ID: {$author}\n") . "[{$post}] {$body}\n\n";
        }

        return $text;
    }

    /** @param list<string> $ids */
    private function tagPage(array $ids): string
    {
        $cards = array_map(static fn (string $id): string => '<article id="post-' . $id . '" class="card thread-card"><h2><a href="/threads/' . $id . '">T</a></h2></article>', $ids);

        return '<h1>#nextdiscovery</h1>' . implode("\n", $cards);
    }

    /**
     * @param array<string, string> $threads
     * @param array<string, list<array{int, string}>> $answers replaces the default answer; status 0 is a dropped connection
     * @return array{int, string, string}
     */
    private function run(array $threads, array $answers = []): array
    {
        $answers += ['/tags/nextdiscovery' => [[200, $this->tagPage(array_map(strval(...), array_keys($threads)))]]];
        foreach ($threads as $id => $text) {
            $answers += ['/api/get_thread?include_authors=1&thread_id=' . $id => [[200, $text]]];
        }
        foreach ([self::RUNNER => 'yes', self::MEMBER => 'yes', self::PENDING => 'no'] as $identity => $approved) {
            $answers['/api/get_profile?identity_id=' . rawurlencode($identity)] = [[200, "Identity-ID: {$identity}\nApproved: {$approved}\n"]];
        }
        $file = tempnam(sys_get_temp_dir(), 'next-question-');
        file_put_contents($file, json_encode($answers, JSON_THROW_ON_ERROR));
        $driver = <<<'PY'
import datetime, json, sys
sys.path.insert(0, sys.argv[1])
import next_question as script
answers = json.load(open(sys.argv[2]))
def fetch_once(url):
    status, text = answers[url[len(sys.argv[3]):]].pop(0)
    if status == 0:
        raise ConnectionResetError(text)
    return status, text
script.fetch_once = fetch_once
script.time.sleep = lambda seconds: None
sys.exit(script.main(['--site', sys.argv[3] + '/', '--by', sys.argv[4].upper().replace('OPENPGP', 'openpgp')], datetime.datetime.strptime(sys.argv[5], '%Y-%m-%dT%H:%M:%SZ')))
PY;
        $process = proc_open(['python3', '-B', '-c', $driver, dirname(__DIR__) . '/scripts', $file, self::SITE, self::RUNNER, self::NOW], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        $code = proc_close($process);
        unlink($file);

        return [$code, $out, $err];
    }

    /** @return list<string> */
    private function ids(string $out): array
    {
        preg_match_all('/^Thread-ID: (.+)$/m', $out, $matches);

        return $matches[1];
    }

    private function render(Application $application, string $path): string
    {
        ob_start();
        $_GET = [];
        parse_str((string) parse_url($path, PHP_URL_QUERY), $_GET);
        $application->handle('GET', $path);

        return (string) ob_get_clean();
    }
}
