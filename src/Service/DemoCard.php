<?php
declare(strict_types=1);

namespace App\Service;

final class DemoCard
{
    // This is a demo payment. Check the fields and discard them without saving or displaying them.
    public static function validate(array $input): void
    {
        foreach (['card_number', 'card_expiry', 'card_cvv'] as $key) {
            if (!is_string($input[$key] ?? null)) {
                throw new \InvalidArgumentException('checkout_card_invalid');
            }
        }
        $number = str_replace(' ', '', $input['card_number']);
        if (
            !preg_match('/^[0-9]{16}$/D', $number) ||
            !preg_match('/^[0-9]{3,4}$/D', $input['card_cvv'])
        ) {
            throw new \InvalidArgumentException('checkout_card_invalid');
        }
        if (!preg_match('/^(0[1-9]|1[0-2])\/([0-9]{2})$/D', $input['card_expiry'], $match)) {
            throw new \InvalidArgumentException('checkout_card_invalid');
        }
        $month = (int) $match[1];
        $year = 2000 + (int) $match[2];
        if ($year * 12 + $month < (int) date('Y') * 12 + (int) date('n')) {
            throw new \InvalidArgumentException('checkout_card_invalid');
        }
    }
}
