<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

/**
 * Turns a reaction write refusal (a RuntimeException message from LocalWriteService) into the
 * two layers in CONTRIBUTING.md "Error messages and diagnostics": a plain message of a few
 * words (with its next step where there is one), and a stable code. The original text is kept for Details as error_detail.
 * A refusal not listed here keeps its own words with code "refused".
 */
final class ReactionRefusal
{
    /** @var list<array{0: string, 1: string, 2: string}> prefix, code, plain message */
    private const KNOWN = [
        ['Only an operator signing in this browser can approve or reject quotes.', 'operator_only',
            'Operator key needed.'],
        ['Only quotes can be approved or rejected.', 'not_a_quote',
            'Not a quote.'],
        ['QDB caption tags may be applied only to QDB quotes.', 'not_a_quote',
            'Not a quote.'],
        ['QDB quote authoring is available only on the QDB site.', 'not_a_quote',
            'Quotes only on QDB.'],
        ['thread_id must refer to a root thread', 'wrong_target',
            'Wrong post. Please reload.'],
        ['This reaction was retracted and cannot be restored.', 'retracted',
            'Taken back. Tap again.'],
        ['Signed reaction ', 'signature',
            'Signature failed. Please reload.'],
        ['Signed offline ', 'signature',
            'Signature failed. Please reload.'],
        ['Detached signature verification failed', 'signature',
            'Signature failed. Please reload.'],
        ['A complete signed reaction record and signature are required.', 'signature',
            'Signature failed. Please reload.'],
        ['Invalid signed reaction record identifier.', 'signature',
            'Signature failed. Please reload.'],
        ['Prepared reaction is expired or does not match this action.', 'signature',
            'Expired. Please reload.'],
        ['intent_id is required for a signed reaction.', 'signature',
            'Signature failed. Please reload.'],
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
