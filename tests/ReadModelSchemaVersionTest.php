<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use ForumRewrite\ReadModel\ReadModelMetadata;
use ForumRewrite\ReadModel\ReadModelSchema;

/**
 * A read-model schema change can't happen quietly (CONTRIBUTING.md, "Read-model
 * schema changes"). The spec's newest `## Version N` section must match
 * `ReadModelMetadata::SCHEMA_VERSION` and record the current schema fingerprint.
 * Changing a table, column or index without bumping the version, or bumping it
 * without documenting it, fails here.
 */
final class ReadModelSchemaVersionTest
{
    private const SPEC = 'docs/specs/read_model_schema_v1.md';

    public function testSpecRecordsTheCurrentSchema(): void
    {
        $problems = self::problems(
            (string) file_get_contents(dirname(__DIR__) . '/' . self::SPEC),
            ReadModelMetadata::SCHEMA_VERSION,
            ReadModelSchema::fingerprint(),
        );
        if ($problems !== []) {
            throw new RuntimeException('READ-MODEL SCHEMA CHANGE not recorded. ' . implode(' ', $problems)
                . ' Follow CONTRIBUTING.md "Read-model schema changes": justify the storage, get it approved, bump SCHEMA_VERSION,'
                . ' and add a "## Version N" section with "Fingerprint: `' . ReadModelSchema::fingerprint() . '`" to ' . self::SPEC . '.');
        }
    }

    public function testCheckCatchesAnUnrecordedChangeAndAMissingSection(): void
    {
        $spec = "## Version 3 — Old\n\nFingerprint: `aaa`\n\n## Version 4 — New\n\nFingerprint: `bbb`\n\nText.\n";
        assertSame([], self::problems($spec, '4', 'bbb'));

        // Schema edited, version not bumped.
        assertSame(1, count(self::problems($spec, '4', 'ccc')));
        // Version bumped, spec not updated.
        assertSame(1, count(self::problems($spec, '5', 'ccc')));
        // Section present but its fingerprint line missing.
        assertSame(1, count(self::problems("## Version 4 — New\n\nText.\n", '4', 'bbb')));
        // A later section that the code doesn't know about.
        assertSame(1, count(self::problems($spec . "\n## Version 5 — Next\n\nFingerprint: `ccc`\n", '4', 'bbb')));
    }

    /** @return list<string> */
    private static function problems(string $spec, string $version, string $fingerprint): array
    {
        preg_match_all('/^## Version (\d+)\b(.*?)(?=^## |\z)/ms', $spec, $sections, PREG_SET_ORDER);
        $byVersion = [];
        foreach ($sections as $section) {
            $byVersion[(int) $section[1]] = $section[2];
        }
        if ($byVersion === []) {
            return ['The spec has no "## Version N" sections.'];
        }

        $newest = max(array_keys($byVersion));
        if ($newest !== (int) $version) {
            return [sprintf('SCHEMA_VERSION is %s but the newest spec section is Version %d.', $version, $newest)];
        }
        if (preg_match('/^Fingerprint: `([a-f0-9]+)`/m', $byVersion[$newest], $match) !== 1) {
            return [sprintf('Version %d has no Fingerprint line.', $newest)];
        }
        if ($match[1] !== $fingerprint) {
            return [sprintf('The schema changed since Version %d was recorded (fingerprint %s, now %s).', $newest, $match[1], $fingerprint)];
        }

        return [];
    }
}
