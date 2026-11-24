<?php

declare(strict_types=1);

namespace Attributes\Strictify\Fields;

/**
 * Overrides the default error message templates of a property, one named
 * argument per default-catalog key (positional arguments follow the same
 * order). The `extra` key is discarded: extra inputs have no owning
 * property.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_PARAMETER)]
final class ErrorMessage implements Field
{
    public string $required = 'Field is required';

    public string $type = 'Must be {expected}';

    public string $alphaDash = 'Must only contain letters, numbers, dashes and underscores';

    public string $alphaDashType = 'Must be a string containing only letters, numbers, dashes and underscores';

    public string $ascii = 'Must only contain ASCII characters';

    public string $asciiType = 'Must be a string containing only ASCII characters';

    public string $between = 'Must be between {expected}';

    public string $betweenType = 'Must be a number between {expected}';

    public string $contains = 'Must contain {expected}';

    public string $datetime = 'Must be a datetime in the format {expected}';

    public string $endsWith = 'Must end with one of: {expected}';

    public string $in = 'Must be one of: {expected}';

    public string $max = 'Must be at most {expected}';

    public string $min = 'Must be at least {expected}';

    public string $multipleOf = 'Must be a multiple of {expected}';

    public string $regex = 'Must match the pattern {expected}';

    public string $size = 'Must have a size {expected}';

    public string $startsWith = 'Must start with one of: {expected}';

    public string $ulid = 'Must be a valid ULID';

    public string $uuid = 'Must be a valid UUID';

    public string $email = 'Must be a valid email address';

    public string $emailDomain = 'Must be an email address on an allowed domain: {expected}';

    public string $url = 'Must be a valid URL';

    public string $urlProtocol = 'Must be a URL using an allowed protocol: {expected}';

    public string $urlDomain = 'Must be a URL on an allowed domain: {expected}';

    public string $domain = 'Must be a valid domain name';

    public string $ip = 'Must be a valid IP address';

    public string $iban = 'Must be a valid IBAN';

    public string $isbn = 'Must be a valid ISBN';

    public string $creditCard = 'Must be a valid credit card number';

    public string $version = 'Must be a valid version string';

    public string $macAddress = 'Must be a valid MAC address';

    public string $alnum = 'Must contain only letters and numbers';

    public string $alpha = 'Must contain only letters';

    public string $digit = 'Must contain only digits';

    public string $xdigit = 'Must contain only hexadecimal digits';

    public string $slug = 'Must be a valid slug';

    public string $base64 = 'Must be valid base64';

    public string $json = 'Must be valid JSON';

    public string $hexRgbColor = 'Must be a valid hex RGB color';

    public string $even = 'Must be an even number';

    public string $odd = 'Must be an odd number';

    public string $positive = 'Must be a positive number';

    public string $negative = 'Must be a negative number';

    public string $primeNumber = 'Must be a prime number';

    public string $containsAny = 'Must contain at least one of: {expected}';

    public string $union = 'Must be {expected}';

    public string $sequenceKeys = 'Must be a sequential list (keys 0, 1, 2, ...)';

    public string $uniqueValues = 'Must contain only unique values';

    public function __construct(
        public readonly string $required = 'Field is required',
        public readonly string $type = 'Must be {expected}',
        public readonly string $alpha_dash = 'Must only contain letters, numbers, dashes and underscores',
        public readonly string $alpha_dash_type = 'Must be a string containing only letters, numbers, dashes and underscores',
        public readonly string $ascii = 'Must only contain ASCII characters',
        public readonly string $ascii_type = 'Must be a string containing only ASCII characters',
        public readonly string $between = 'Must be between {expected}',
        public readonly string $between_type = 'Must be a number between {expected}',
        public readonly string $contains = 'Must contain {expected}',
        public readonly string $datetime = 'Must be a datetime in the format {expected}',
        public readonly string $ends_with = 'Must end with one of: {expected}',
        public readonly string $in = 'Must be one of: {expected}',
        public readonly string $max = 'Must be at most {expected}',
        public readonly string $min = 'Must be at least {expected}',
        public readonly string $multiple_of = 'Must be a multiple of {expected}',
        public readonly string $regex = 'Must match the pattern {expected}',
        public readonly string $size = 'Must have a size {expected}',
        public readonly string $starts_with = 'Must start with one of: {expected}',
        public readonly string $ulid = 'Must be a valid ULID',
        public readonly string $uuid = 'Must be a valid UUID',
        public readonly string $union = 'Must be {expected}',
        public readonly string $sequence_keys = 'Must be a sequential list (keys 0, 1, 2, ...)',
    ) {}
}
