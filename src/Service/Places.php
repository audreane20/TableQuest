<?php
declare(strict_types=1);

namespace App\Service;

class Places
{
    public function __construct(private string $key) {}
    public function ready(): bool
    {
        return $this->key !== '' && function_exists('curl_init');
    }

    protected function request(string $path, ?array $body, string $fields): array
    {
        if (!$this->ready()) {
            throw new \InvalidArgumentException('places_unavailable');
        }
        $handle = curl_init('https://places.googleapis.com/v1/' . $path);
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'X-Goog-Api-Key: ' . $this->key,
                'X-Goog-FieldMask: ' . $fields,
            ],
        ]);
        if ($body !== null) {
            curl_setopt($handle, CURLOPT_POST, true);
            curl_setopt($handle, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR));
        }
        $raw = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);
        if ($raw === false || $status !== 200) {
            throw new \InvalidArgumentException('places_unavailable');
        }
        $result = json_decode($raw, true);
        if (!is_array($result)) {
            throw new \InvalidArgumentException('places_unavailable');
        }
        return $result;
    }

    public function search(string $input, string $token): array
    {
        $result = $this->request(
            'places:autocomplete',
            ['input' => $input, 'includedRegionCodes' => ['ca'], 'sessionToken' => $token],
            'suggestions.placePrediction.placeId,suggestions.placePrediction.text',
        );
        $items = [];
        foreach ($result['suggestions'] ?? [] as $suggestion) {
            $place = $suggestion['placePrediction'] ?? [];
            if (isset($place['placeId'], $place['text']['text'])) {
                $items[] = ['id' => $place['placeId'], 'label' => $place['text']['text']];
            }
        }
        return $items;
    }

    public function address(string $id, string $token): array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{1,255}$/D', $id)) {
            throw new \InvalidArgumentException('checkout_address_invalid');
        }
        $result = $this->request(
            'places/' . rawurlencode($id) . '?sessionToken=' . rawurlencode($token),
            null,
            'id,addressComponents',
        );
        // Look up each address part by type since Google can return them in a different order.
        $parts = [];
        foreach ($result['addressComponents'] ?? [] as $component) {
            foreach ($component['types'] ?? [] as $type) {
                $parts[$type] = $component;
            }
        }
        $data = [
            'address' => trim(
                ($parts['street_number']['longText'] ?? '') .
                    ' ' .
                    ($parts['route']['longText'] ?? ''),
            ),
            'city' =>
                $parts['locality']['longText'] ??
                ($parts['postal_town']['longText'] ??
                    ($parts['sublocality_level_1']['longText'] ?? '')),
            'province' => $parts['administrative_area_level_1']['shortText'] ?? '',
            'postal' => $parts['postal_code']['longText'] ?? '',
            'country' => $parts['country']['shortText'] ?? '',
            'place_id' => $result['id'] ?? $id,
        ];
        if (
            empty($parts['street_number']) ||
            empty($parts['route']) ||
            !$data['city'] ||
            !$data['province'] ||
            !$data['postal'] ||
            $data['country'] !== 'CA'
        ) {
            throw new \InvalidArgumentException('checkout_address_invalid');
        }
        return $data;
    }
}
