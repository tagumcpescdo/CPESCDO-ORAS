<?php
declare(strict_types=1);

namespace App\Core;

use App\Exceptions\ValidationException;

final class Validator
{
    /**
     * Rejects input keys not in the endpoint allowlist.
     * @param list<string> $allowed
     */
    public function rejectUnknown(array $input, array $allowed): void
    {
        $unknown = array_diff(array_keys($input), $allowed);
        if ($unknown !== []) {
            throw new ValidationException('Request contains unsupported fields.');
        }
    }

    /** Validates and returns an ISO calendar date. */
    public function date(mixed $value, string $field): string
    {
        if (!is_string($value)) {
            throw new ValidationException("A valid $field is required.");
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = \DateTimeImmutable::getLastErrors();
        if ($date === false || $date->format('Y-m-d') !== $value
            || (is_array($errors) && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            throw new ValidationException("A valid $field is required.");
        }
        return $value;
    }

    /** Validates a 24-hour time and normalizes it to seconds. */
    public function time(mixed $value, string $field): string
    {
        if (!is_string($value) || preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $value) !== 1) {
            throw new ValidationException("A valid $field is required.");
        }
        return strlen($value) === 5 ? $value . ':00' : $value;
    }
}
