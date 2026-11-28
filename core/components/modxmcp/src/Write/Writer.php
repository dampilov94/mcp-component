<?php
namespace ModxMCP\Write;

use ModxMCP\Context;

/** Runs the body of a write call inside a Transaction. */
final class Writer {
    /**
     * @param callable $body function (Transaction $tx): array — returns
     *        ['result' => array, 'summary' => string, 'undoes' => int[]?, 'informational' => bool?].
     * @param bool $preview the body only inspects the locked state
     * @param bool $skipLint a real change should record an explicit request to bypass lint errors
     * @return array [result, commit info]
     */
    public static function run(Context $context, $tool, callable $body, bool $preview = false, bool $skipLint = false) {
        $tx = new Transaction($context, $tool, $preview);
        $outer = $context->transaction;
        $context->transaction = $tx;
        try {
            $out = $body($tx);
            $summary = $out['summary'] ?? $tool;
            if ($skipLint) { $summary = '[skip_lint] ' . $summary; }
            $info = $tx->commit($summary, $out['undoes'] ?? array(), !empty($out['informational']));
            return array($out['result'], $info);
        } catch (\Throwable $e) {
            $tx->rollback();
            throw $e;
        } finally {
            $context->transaction = $outer;
            $tx->release();
        }
    }
}
