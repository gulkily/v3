#!/usr/bin/env python3
"""Say which research question comes next (docs/agents/research_questions.md).

Read-only, standard library only. It lists the site's threads tagged #nextdiscovery,
leaves out the answered ones, and prints the rest in the order runs take them: most
likes, then the higher grade, then the oldest. Every run therefore picks the same one.

    python3 -I scripts/next_question.py --site https://zenmemes.com --by openpgp:<your fingerprint>

--by is the account that does the research (repeat it for more than one). Only its
"Started:", "Stopped:", "Skipped:" and "Grade:" replies count.

Exit status: 0 the list is complete; 3 the site could not be read, so pick nothing.
"""
import argparse
import datetime
import html
import http.client
import re
import sys
import time
import urllib.error
import urllib.parse
import urllib.request

TAG = 'nextdiscovery'
ANSWERED_TAG = 'discovery'
HOLD = datetime.timedelta(hours=2)
RETRY_WAITS = (5, 20, 60)
MAX_PAGES = 50
TIME = r'(\d{4}-\d\d-\d\dT\d\d:\d\d(?::\d\d)?Z)'


class Unreadable(Exception):
    pass


def fetch_once(url):
    """(status, text); raises OSError when no answer arrived."""
    request = urllib.request.Request(url, headers={'User-Agent': 'v3-next-question'})
    try:
        with urllib.request.urlopen(request, timeout=30) as response:
            return response.status, response.read().decode('utf-8', 'replace')
    except urllib.error.HTTPError as error:
        with error:
            return error.code, ''


def fetch(url, waits=RETRY_WAITS, pause=1.0, missing_ok=False):
    """One page. A dropped connection, a 429 or a 5xx is tried again after each wait."""
    for wait in tuple(waits) + (None,):
        time.sleep(pause)  # the host answers bursts with 429
        try:
            status, text = fetch_once(url)
        except (OSError, http.client.HTTPException) as error:
            problem = '%s: %s' % (type(error).__name__, error)
        else:
            if status == 200:
                return text
            if status == 404 and missing_ok:
                return None
            problem = 'HTTP %d' % status
            if status != 429 and status < 500:
                wait = None
        if wait is None:
            raise Unreadable('%s: %s' % (url, problem))
        print('Retry: %s (%s); waiting %s seconds' % (url, problem, wait), file=sys.stderr, flush=True)
        time.sleep(wait)


def tagged_threads(site, get):
    """Thread IDs on the tag's pages. None yet is a 404; any other surprise is an error."""
    found = []
    url = site + '/tags/' + TAG
    for _ in range(MAX_PAGES):
        page = get(url, missing_ok=not found)
        if page is None:
            return found
        if '<h1>#%s</h1>' % TAG not in page:
            raise Unreadable(url + ': this is not the #%s tag page' % TAG)
        cards = page.count('class="card thread-card"')
        ids = re.findall(r'<h2><a href="/threads/([A-Za-z0-9_-]+)">', page)
        if cards != len(ids) or not ids:
            raise Unreadable('%s: found %d threads but could read %d' % (url, cards, len(ids)))
        found += [thread_id for thread_id in ids if thread_id not in found]
        following = re.search(r'<a class="nav-link" rel="next" href="([^"]+)"', page)
        if following is None:
            return found
        url = urllib.parse.urljoin(url, html.unescape(following.group(1)))
    raise Unreadable(site + ': more than %d pages of questions' % MAX_PAGES)


def parse_thread(text):
    """Headers and posts of GET /api/get_thread?include_authors=1."""
    head, _, rest = text.partition('\n\n')
    headers = dict(line.split(': ', 1) for line in head.splitlines() if ': ' in line)
    posts = []
    author = ''
    for line in rest.splitlines():
        if line.startswith('Post-ID: '):
            author = ''
        elif line.startswith('Author-Identity-ID: '):
            author = line.split(': ', 1)[1].strip().lower()
        else:
            post = re.match(r'\[([A-Za-z0-9_-]+)\] (\(retracted\) )?(.*)$', line)
            if post:
                posts.append({'id': post.group(1), 'author': author, 'body': '' if post.group(2) else post.group(3)})
    return headers, posts


def parse_time(value):
    value = value if value.count(':') == 2 else value[:-1] + ':00Z'
    return datetime.datetime.strptime(value, '%Y-%m-%dT%H:%M:%SZ')


def ends_with_tag(body, tag):
    """The closing run of hashtags holds the tag (get_thread prints a post on one line)."""
    run = re.search(r'(?:^|\s)((?:#[A-Za-z0-9-]+\s*)+)$', body)
    return run is not None and '#' + tag in run.group(1).lower().split()


def describe(thread_id, text, researchers, approved, now):
    headers, posts = parse_thread(text)
    try:
        likes = int(headers['Score-Total'])
        asked = parse_time(headers['Created-At'])
        retracted = headers['Retracted']
    except (KeyError, ValueError):
        raise Unreadable('%s: the thread text has no readable Score-Total, Created-At or Retracted' % thread_id)
    question = {'id': thread_id, 'title': headers.get('Subject', ''), 'likes': likes, 'grade': None, 'asked': asked,
                'asker': posts[0]['author'] if posts else '', 'started': None, 'state': 'open'}
    if retracted != 'no':
        question['state'] = 'retracted'
        return question
    for post in posts:
        if ends_with_tag(post['body'], ANSWERED_TAG) and approved(post['author']):
            question['state'] = 'answered'
            return question
        if post['author'] not in researchers:
            continue
        started = re.match(r'Started: ' + TIME, post['body'])
        grade = re.match(r'Grade: (0\.\d\d?|1\.00?)(?!\d)', post['body'])
        if started:
            question['started'] = parse_time(started.group(1))
            question['held'] = True
        elif re.match(r'Stopped: ', post['body']):
            question['held'] = False
        elif re.match(r'Skipped: ', post['body']):
            question['skipped'] = True
        elif grade:
            question['grade'] = float(grade.group(1))
    if question.get('skipped'):
        question['state'] = 'skipped'
    elif question['started'] is not None:
        fresh = question.get('held') and now - question['started'] < HOLD
        question['state'] = 'started' if fresh else 'unfinished'
    elif likes < 1 and not approved(question['asker']):
        question['state'] = 'waiting'
    return question


def order(question):
    return (-question['likes'], -(question['grade'] if question['grade'] is not None else -1), question['asked'], question['id'])


def main(argv=None, now=None):
    parser = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    parser.add_argument('--site', required=True, help='Site address, such as https://zenmemes.com')
    parser.add_argument('--by', action='append', required=True, metavar='IDENTITY', help='openpgp:<fingerprint> of the account doing the research')
    args = parser.parse_args(argv)
    site = args.site.rstrip('/')
    researchers = {identity.lower() for identity in args.by}
    now = now or datetime.datetime.now(datetime.timezone.utc).replace(tzinfo=None)
    known = {'': False}

    def approved(identity):
        if identity not in known:
            profile = fetch(site + '/api/get_profile?identity_id=' + urllib.parse.quote(identity), missing_ok=True)
            known[identity] = profile is not None and '\nApproved: yes' in profile
        return known[identity]

    try:
        questions = []
        for thread_id in tagged_threads(site, fetch):
            text = fetch(site + '/api/get_thread?include_authors=1&thread_id=' + urllib.parse.quote(thread_id))
            questions.append(describe(thread_id, text, researchers, approved, now))
    except Unreadable as error:
        print('Error: could not read the questions, so pick nothing this run. ' + str(error), file=sys.stderr)
        return 3

    waiting = sorted((q for q in questions if q['state'] not in ('answered', 'retracted')), key=order)
    ready = [q for q in waiting if q['state'] in ('open', 'unfinished')]
    own_today = [q for q in questions if q['asker'] in researchers and now - q['asked'] < datetime.timedelta(days=1)]
    print('Next: ' + (ready[0]['id'] if ready else 'none'))
    print('Open: %d' % sum(q['state'] != 'skipped' for q in waiting))
    print('Asked-By-You-Last-24h: %d' % len(own_today))
    for question in waiting:
        print()
        print('Question: ' + question['title'])
        print('Thread-ID: ' + question['id'])
        print('URL: %s/threads/%s' % (site, question['id']))
        print('State: ' + question['state'])
        print('Likes: %d' % question['likes'])
        print('Grade: ' + ('none' if question['grade'] is None else '%.2f' % question['grade']))
        print('Asked: ' + question['asked'].strftime('%Y-%m-%dT%H:%M:%SZ'))
    return 0


if __name__ == '__main__':
    sys.exit(main())
