<?php

namespace RRZE\MultisiteManager\Support;

use RRZE\MultisiteManager\Config;

defined('ABSPATH') || exit;

/** Decodes serialized scalar and array values without allowing PHP objects. */
class SafeSerializedValue {

    /** @return array{valid: bool, value: mixed, serialized: bool} */
    public function decode(mixed $value, int $maxBytes = Config::SAFE_SERIALIZED_VALUE_MAX_BYTES): array {
        if (!is_string($value) || !is_serialized($value)) {
            return ['valid' => true, 'value' => $value, 'serialized' => false];
        }

        $value = trim($value);

        if (strlen($value) > max(1, $maxBytes) || preg_match('/^(?:O|C):\d+:/', $value) === 1) {
            return ['valid' => false, 'value' => null, 'serialized' => true];
        }

        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- corrupt serialized data raises a notice; the false result is handled below; objects are rejected before decoding and allowed_classes is false; the value is size-limited.
        $decoded = @unserialize($value, ['allowed_classes' => false]);

        if (($decoded === false && $value !== 'b:0;') || is_object($decoded)) {
            return ['valid' => false, 'value' => null, 'serialized' => true];
        }

        return ['valid' => true, 'value' => $decoded, 'serialized' => true];
    }
}
