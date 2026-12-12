<?php

namespace App\Support\Documents;

/**
 * Warnings raised while a workflow action ran (e.g. over budget in warn mode,
 * X6), shown by the screen afterwards. Per request.
 */
final class WorkflowWarnings
{
    /** @var list<string> */
    private static array $messages = [];

    public static function add(string $message): void
    {
        self::$messages[] = $message;
    }

    /** @return list<string> */
    public static function pull(): array
    {
        $out = array_values(array_unique(self::$messages));
        self::$messages = [];

        return $out;
    }
}
