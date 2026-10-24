<?php
declare(strict_types=1);

namespace App\Validation;

final class OrderInputValidator
{
    public static function validate(array $input): array
    {
        $errors = [];

        $required = [
            'name' => 100,
            'email' => 254,
            'phone' => 30,
            'address' => 200,
            'city' => 100,
            'province' => 100,
            'postal' => 10,
            'method' => 20,
        ];

        foreach ($required as $field => $maximum) {
            if (
                !isset($input[$field])
                || !is_string($input[$field])
            ) {
                $errors[$field] = "$field is required and must be a string.";
                continue;
            }

            $value = trim($input[$field]);

            if ($value === '' || mb_strlen($value) > $maximum) {
                $errors[$field] =
                    "$field must contain between 1 and $maximum characters.";
            }
        }

        $optional = [
            'apartment' => 50,
            'comments' => 1000,
            'promo' => 20,
            'place_id' => 255,
        ];

        foreach ($optional as $field => $maximum) {
            if (!array_key_exists($field, $input)) {
                continue;
            }

            if (
                !is_string($input[$field])
                || mb_strlen(trim($input[$field])) > $maximum
            ) {
                $errors[$field] =
                    "$field must be a string of at most $maximum characters.";
            }
        }

        if (
            !isset($errors['email'])
            && !filter_var(trim($input['email']), FILTER_VALIDATE_EMAIL)
        ) {
            $errors['email'] = 'Enter a valid email address.';
        }

        if (!isset($errors['phone'])) {
            $phone = trim($input['phone']);
            $digits = preg_replace('/\D/', '', $phone);

            if (
                !preg_match('/^[+0-9(). -]{7,30}$/D', $phone)
                || strlen($digits) < 7
                || strlen($digits) > 15
            ) {
                $errors['phone'] = 'Enter a valid phone number.';
            }
        }

        if (
            !isset($errors['province'])
            && strtoupper(trim($input['province'])) !== 'QC'
        ) {
            $errors['province'] = 'province must be QC.';
        }

        if (
            !isset($errors['postal'])
            && !preg_match(
                '/^[GHJ][0-9][ABCEGHJ-NPRSTV-Z] ?[0-9][ABCEGHJ-NPRSTV-Z][0-9]$/D',
                strtoupper(trim($input['postal']))
            )
        ) {
            $errors['postal'] = 'Enter a valid Quebec postal code.';
        }

        if (
            !isset($errors['method'])
            && !in_array(trim($input['method']), ['pickup', 'delivery'], true)
        ) {
            $errors['method'] = 'method must be pickup or delivery.';
        }

        if (
            array_key_exists('promo', $input)
            && !isset($errors['promo'])
            && !in_array(
                strtoupper(trim($input['promo'])),
                ['', 'TABLE10'],
                true
            )
        ) {
            $errors['promo'] = 'promo must be empty or TABLE10.';
        }

        // Match the existing checkout model's string flag.
        $billingSame = $input['billing_same'] ?? null;

        if (!in_array($billingSame, ['0', '1'], true)) {
            $errors['billing_same'] =
                'billing_same is required and must be the string "0" or "1".';
        }

        $billingFields = [
            'address',
            'city',
            'province',
            'postal',
            'apartment',
            'place_id',
        ];

        foreach ($billingFields as $field) {
            $key = 'billing_' . $field;
            $requiredField = $billingSame === '0'
                && !in_array($field, ['apartment', 'place_id'], true);

            if (!array_key_exists($key, $input)) {
                if ($requiredField) {
                    $errors[$key] = "$key is required.";
                }

                continue;
            }

            if (
                !is_string($input[$key])
                || strlen(trim($input[$key])) > 255
                || ($requiredField && trim($input[$key]) === '')
            ) {
                $errors[$key] =
                    "$key must be a string of at most 255 bytes"
                    . ($requiredField ? ' and cannot be empty.' : '.');
            }
        }

        if ($billingSame === '0') {
            $provinces = [
                'AB', 'BC', 'MB', 'NB', 'NL', 'NS', 'NT',
                'NU', 'ON', 'PE', 'QC', 'SK', 'YT',
            ];

            if (
                !isset($errors['billing_province'])
                && !in_array(
                    strtoupper(trim($input['billing_province'])),
                    $provinces,
                    true
                )
            ) {
                $errors['billing_province'] =
                    'Enter a valid Canadian province or territory code.';
            }

            if (
                !isset($errors['billing_postal'])
                && !preg_match(
                    '/^[ABCEGHJ-NPRSTVXY][0-9][ABCEGHJ-NPRSTV-Z] ?[0-9][ABCEGHJ-NPRSTV-Z][0-9]$/D',
                    strtoupper(trim($input['billing_postal']))
                )
            ) {
                $errors['billing_postal'] =
                    'Enter a valid Canadian postal code.';
            }
        }

        if (
            array_key_exists('language', $input)
            && !in_array($input['language'], ['en', 'fr'], true)
        ) {
            $errors['language'] = 'language must be en or fr.';
        }

        return $errors;
    }
}