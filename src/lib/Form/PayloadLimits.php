<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Form;

/**
 * What a visitor may send, whatever the form says: at most so many values, none longer than so many characters (a line break sent as CRLF counts for one). It stops a request
 * made to be large before it is read into a form.
 *
 * @internal
 */
final class PayloadLimits
{
    /** @param array<array-key, mixed> $payload What was posted under the name of the form */
    public static function within(array $payload, int $maxFields, int $maxLength): bool
    {
        if (count($payload) > $maxFields) {
            return false;
        }

        return self::valuesWithin($payload, $maxLength, 0);
    }

    /** @param array<array-key, mixed> $values */
    private static function valuesWithin(array $values, int $maxLength, int $depth): bool
    {
        // a form sends strings and lists of strings: anything deeper is not from one
        if ($depth > 3) {
            return false;
        }

        foreach ($values as $value) {
            if (is_array($value) ? !self::valuesWithin($value, $maxLength, $depth + 1) : (is_string($value) && mb_strlen(str_replace("\r\n", "\n", $value)) > $maxLength)) {
                return false;
            }
        }

        return true;
    }
}
