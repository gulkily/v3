<?php

declare(strict_types=1);

namespace ForumRewrite\Scoring;

use PDO;

/** Read-only score-to-label mappings. Only public labels leave this boundary. */
final class FastmodDerivedTags
{
    /**
     * Each mapping names its score source. With the local source, the mapping follows the current
     * local model's build and threshold; there is no fallback to LLM scores, so a missing model
     * (or one without a threshold) gives no derived tags for that rubric.
     * Without a project root, every mapping reads LLM scores.
     *
     * @return array<string,array{rubric:string, threshold:float, source?:string, build?:string}>
     */
    public static function mappings(array $private, ?string $projectRoot = null): array
    {
        $source = $projectRoot === null ? FastmodRubricSources::LLM : (new FastmodRubricSources($projectRoot))->source('meta');
        if ($source !== FastmodRubricSources::LOCAL) {
            return ['meta' => ['rubric' => 'meta', 'threshold' => FastmodMetaConfig::threshold($private)]];
        }
        $model = (new LocalMetaFiles($projectRoot))->loadModel();
        if ($model === null || $model->threshold() === null) {
            error_log('Fastmod meta tags come from the local model, but ' . ($model === null
                ? 'no current local model exists; retrain it on Tools → Fastmod.'
                : 'the local model has no threshold; check its training report and retrain.'));
            return [];
        }
        return ['meta' => ['rubric' => 'meta', 'threshold' => (float) $model->threshold(),
            'source' => FastmodRubricSources::LOCAL, 'build' => $model->buildId()]];
    }

    /** @return array<string,array<string,list<string>>> Post ID => content hash => labels. */
    public static function candidates(string $path, string $revision, array $mappings): array
    {
        if (!is_file($path) || $mappings === []) return [];
        $private = new PDO('sqlite:file:' . $path . '?mode=ro');
        $private->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $hasLegacy = $private->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='fastmod_meta'")->fetchColumn();
        $suppressed = $hasLegacy
            ? array_fill_keys($private->query('SELECT post_id FROM fastmod_meta WHERE suppressed=1')->fetchAll(PDO::FETCH_COLUMN), true)
            : [];
        $llm = array_filter($mappings, static fn (array $m): bool => ($m['source'] ?? FastmodRubricSources::LLM) === FastmodRubricSources::LLM);
        $local = array_diff_key($mappings, $llm);
        $tags = [];
        $add = static function (string $tag, string $postId, string $hash, mixed $score, float $threshold) use (&$tags, $suppressed): void {
            if ($tag === 'meta' && isset($suppressed[$postId])) return;
            if ((!is_int($score) && !is_float($score)) || !is_finite((float) $score)
                || $score < 0 || $score > 1 || $score < $threshold) return;
            if (!in_array($tag, $tags[$postId][$hash] ?? [], true)) $tags[$postId][$hash][] = $tag;
        };
        $columns = $private->query('PRAGMA table_info(post_fast_scores)')->fetchAll(PDO::FETCH_COLUMN, 1);
        if ($llm !== [] && in_array('scores_json', $columns, true)) {
            $query = $private->prepare("SELECT post_id, content_hash, scores_json FROM post_fast_scores WHERE rubric_revision=? AND status='scored'");
            $query->execute([$revision]);
            while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
                $scores = json_decode($row['scores_json'] ?? '', true);
                if (!is_array($scores)) continue;
                foreach ($llm as $tag => $mapping) {
                    $add($tag, (string) $row['post_id'], (string) $row['content_hash'], $scores[$mapping['rubric']] ?? null, (float) $mapping['threshold']);
                }
            }
        }
        $hasLocal = $private->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='local_rubric_scores'")->fetchColumn();
        if ($local !== [] && $hasLocal) {
            $query = $private->prepare('SELECT post_id, content_hash, probability FROM local_rubric_scores WHERE rubric=? AND model_build=?');
            foreach ($local as $tag => $mapping) {
                $query->execute([$mapping['rubric'], (string) ($mapping['build'] ?? '')]);
                while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
                    $add($tag, (string) $row['post_id'], (string) $row['content_hash'], (float) $row['probability'], (float) $mapping['threshold']);
                }
            }
        }
        return $tags;
    }
}
