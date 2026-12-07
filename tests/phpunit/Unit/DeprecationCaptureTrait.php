<?php

namespace phpunit\Unit;

/**
 * PHPUnit 10 has no expectUserDeprecationMessage(): the deprecations are caught with an error handler.
 */
trait DeprecationCaptureTrait
{
    /**
     * @return list<string> the messages of the deprecations triggered by $callable
     */
    private static function captureDeprecations(callable $callable): array
    {
        $deprecations = [];
        set_error_handler(
            static function (int $level, string $message) use (&$deprecations): bool {
                $deprecations[] = $message;

                return true;
            },
            E_USER_DEPRECATED,
        );

        try {
            $callable();
        } finally {
            restore_error_handler();
        }

        return $deprecations;
    }
}
