<?php

declare(strict_types=1);

function checkoutItems(array $input): array
{
    if (array_keys($input) !== ['items'] || !is_array($input['items']) || !array_is_list($input['items'])
        || count($input['items']) < 1 || count($input['items']) > 50) {
        throw new ApiException(422, 'invalid_cart', 'Send between 1 and 50 seller offers. Prices and totals are not accepted.');
    }
    $items = [];
    foreach ($input['items'] as $item) {
        if ($item instanceof stdClass) $item = (array) $item;
        if (!is_array($item) || count($item) !== 2 || !array_key_exists('offer_id', $item) || !array_key_exists('quantity', $item)
            || !is_int($item['offer_id']) || $item['offer_id'] < 1 || $item['offer_id'] > 2147483647
            || !is_int($item['quantity']) || $item['quantity'] < 1 || $item['quantity'] > 99
            || isset($items[$item['offer_id']])) {
            throw new ApiException(422, 'invalid_cart', 'Each offer must have a unique integer offer_id and a quantity from 1 to 99.');
        }
        $items[$item['offer_id']] = ['offer_id' => $item['offer_id'], 'quantity' => $item['quantity']];
    }
    ksort($items, SORT_NUMERIC);
    return array_values($items);
}

function checkoutToken(mixed $token): string
{
    if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
        throw new ApiException(400, 'invalid_quote', 'Choose a valid checkout quote.');
    }
    return $token;
}
