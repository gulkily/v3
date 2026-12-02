<?php

declare(strict_types=1);

/** The offline reader leaves out posts marked as agent for a reader whose agent_view cookie says hide. */
final class AgentOptOutOfflineReaderTest
{
    public function testBoardLeavesOutMarkedThreadsOnlyWhenHiding(): void
    {
        assertSame(['t1', 't2'], $this->boardIds(''));
        assertSame(['t1', 't2'], $this->boardIds('theme-hint=dark'));
        assertSame(['t1'], $this->boardIds('theme-hint=dark; agent_view=hide'));
        assertSame(['t1', 't2'], $this->boardIds('agent_view=show'));
        // An older snapshot without the list hides nothing.
        assertSame(['t1', 't2'], $this->boardIds('agent_view=hide', false));
    }

    /** @return list<string> */
    private function boardIds(string $cookie, bool $hasMarks = true): array
    {
        $script = <<<'NODE'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[1], 'utf8');
global.window = {};
global.document = { addEventListener() {}, cookie: process.argv[2] };
const hasMarks = process.argv[3] === '1';
vm.runInThisContext(source);
const rows = [
  ['t1', 'One', '', 0, '2026-01-01T00:00:00Z', 'A', '2026-01-01T00:00:00Z', '[]', '["general"]', 0],
  ['t2', 'Two', '', 0, '2026-01-02T00:00:00Z', 'B', '2026-01-02T00:00:00Z', '[]', '["general"]', 0],
];
const database = { exec(sql) {
  if (sql.includes('sqlite_master')) return hasMarks ? [{ values: [['agent_marked_posts']] }] : [];
  if (sql.includes('FROM agent_marked_posts')) return [{ values: [['t2']] }];
  return [{ values: rows }];
} };
process.stdout.write(JSON.stringify(window.forumOfflineSnapshot.boardRows(database).map((row) => row.id)));
NODE;
        $command = sprintf('node -e %s %s %s %s', escapeshellarg($script), escapeshellarg(__DIR__ . '/../public/assets/offline_reader.js'),
            escapeshellarg($cookie), $hasMarks ? '1' : '0');
        exec($command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException('Offline reader helper failed: ' . implode("\n", $output));
        }

        return json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR);
    }
}
