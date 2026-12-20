<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

/**
 * Turns a reaction write refusal (a RuntimeException message from LocalWriteService) into the
 * two layers in CONTRIBUTING.md "Error messages and diagnostics": one plain sentence with a
 * next step, and a stable code. The original text is kept for Details as error_detail.
 * A refusal not listed here keeps its own words with code "refused".
 */
final class ReactionRefusal
{
    /** @var list<array{0: string, 1: string, 2: string}> prefix, code, plain message */
    private const KNOWN = [
        ['Only an operator signing in this browser can approve or reject quotes.', 'operator_only',
            "Only an operator can approve or reject quotes, and this browser's key isn't an operator's."],
        ['Only quotes can be approved or rejected.', 'not_a_quote',
            "This isn't a quote, so it can't be approved or rejected. Reload the page."],
        ['QDB caption tags may be applied only to QDB quotes.', 'not_a_quote',
            "This isn't a quote, so it can't be voted on that way. Reload the page."],
        ['QDB quote authoring is available only on the QDB site.', 'not_a_quote',
            "Quotes can only be added on the QDB site."],
        ['thread_id must refer to a root thread', 'wrong_target',
            "This couldn't be saved on this post. Reload the page and try again."],
        ['This reaction was retracted and cannot be restored.', 'retracted',
            'This was taken back and can\'t be restored. Tap again to add a new one.'],
        ['Signed reaction ', 'signature',
            "Your browser's signature for this didn't check out. Reload the page and try again."],
        ['Signed offline ', 'signature',
            "Your browser's signature for this didn't check out. Reload the page and try again."],
        ['Detached signature verification failed', 'signature',
            "Your browser's signature for this didn't check out. Reload the page and try again."],
        ['A complete signed reaction record and signature are required.', 'signature',
            "Your browser's signature for this didn't check out. Reload the page and try again."],
        ['Invalid signed reaction record identifier.', 'signature',
            "Your browser's signature for this didn't check out. Reload the page and try again."],
        ['Prepared reaction is expired or does not match this action.', 'signature',
            'This took too long to confirm. Reload the page and try again.'],
        ['intent_id is required for a signed reaction.', 'signature',
            "Your browser's signature for this didn't check out. Reload the page and try again."],
    ];

    /**
     * @return array{code: string, message: string, detail: string}
     */
    public static function explain(string $serverMessage): array
    {
        $original = trim(preg_replace('/\s+/', ' ', $serverMessage) ?? $serverMessage);
        foreach (self::KNOWN as [$prefix, $code, $message]) {
            if (str_starts_with($original, $prefix)) {
                return ['code' => $code, 'message' => $message, 'detail' => $original];
            }
        }

        return ['code' => 'refused', 'message' => $original !== '' ? $original : 'This couldn\'t be saved.', 'detail' => $original];
    }

    /**
     * The plain-text error lines for a refused reaction request.
     */
    public static function responseLines(string $serverMessage): string
    {
        $refusal = self::explain($serverMessage);
        $lines = 'error=' . $refusal['message'] . "\n" . 'error_code=' . $refusal['code'] . "\n";
        if ($refusal['detail'] !== '' && $refusal['detail'] !== $refusal['message']) {
            $lines .= 'error_detail=' . $refusal['detail'] . "\n";
        }

        return $lines;
    }
}
