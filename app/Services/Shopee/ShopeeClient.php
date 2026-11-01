<?php

namespace App\Services\Shopee;

use App\Models\ShopeeConnection;
use Illuminate\Support\Facades\Http;

/**
 * Shopee Open Platform API v2 (https://open.shopee.com). Needs a partner_id and partner_key
 * from a Shopee developer app (SHOPEE_PARTNER_ID / SHOPEE_PARTNER_KEY in .env); the shop owner
 * then authorizes the app once through authorizationUrl().
 */
class ShopeeClient
{
    private string $partnerId;
    private string $partnerKey;
    private string $baseUrl;

    public function __construct()
    {
        $this->partnerId = (string) config('services.shopee.partner_id');
        $this->partnerKey = (string) config('services.shopee.partner_key');
        $this->baseUrl = rtrim((string) config('services.shopee.base_url'), '/');
    }

    public function isConfigured(): bool
    {
        return $this->partnerId !== '' && $this->partnerKey !== '' && $this->baseUrl !== '';
    }

    /** Page where the shop owner logs in to Shopee and allows this app; Shopee then returns to $redirect with code and shop_id. */
    public function authorizationUrl(string $redirect): string
    {
        $path = '/api/v2/shop/auth_partner';
        $timestamp = time();

        return $this->baseUrl . $path . '?' . http_build_query([
            'partner_id' => (int) $this->partnerId,
            'timestamp' => $timestamp,
            'sign' => $this->sign($this->partnerId . $path . $timestamp),
            'redirect' => $redirect,
        ]);
    }

    /** Trade the code from the authorization redirect for tokens and save the connection. */
    public function connect(string $code, int $shopId): ShopeeConnection
    {
        $tokens = $this->publicPost('/api/v2/auth/token/get', ['code' => $code, 'shop_id' => $shopId]);

        ShopeeConnection::query()->delete();

        return ShopeeConnection::create([
            'shop_id' => $shopId,
            'access_token' => $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'],
            'access_token_expires_at' => now()->addSeconds((int) ($tokens['expire_in'] ?? 14400)),
        ]);
    }

    /** @return string[] order_sn of the orders created or changed in the period (unix timestamps, at most 15 days apart) */
    public function orderSnsUpdatedBetween(ShopeeConnection $connection, int $from, int $to): array
    {
        $orderSns = [];
        $cursor = '';
        do {
            $response = $this->shopGet($connection, '/api/v2/order/get_order_list', [
                'time_range_field' => 'update_time',
                'time_from' => $from,
                'time_to' => $to,
                'page_size' => 100,
                'cursor' => $cursor,
            ]);
            foreach ($response['order_list'] ?? [] as $order) {
                $orderSns[] = (string) $order['order_sn'];
            }
            $cursor = (string) ($response['next_cursor'] ?? '');
        } while (!empty($response['more']) && $cursor !== '');

        return $orderSns;
    }

    /** @param string[] $orderSns at most 50 */
    public function orderDetails(ShopeeConnection $connection, array $orderSns): array
    {
        $response = $this->shopGet($connection, '/api/v2/order/get_order_detail', [
            'order_sn_list' => implode(',', $orderSns),
            'response_optional_fields' => 'buyer_username,item_list,total_amount',
        ]);

        return $response['order_list'] ?? [];
    }

    private function refreshToken(ShopeeConnection $connection): void
    {
        $tokens = $this->publicPost('/api/v2/auth/access_token/get', [
            'refresh_token' => $connection->refresh_token,
            'shop_id' => $connection->shop_id,
        ]);

        $connection->update([
            'access_token' => $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'],
            'access_token_expires_at' => now()->addSeconds((int) ($tokens['expire_in'] ?? 14400)),
        ]);
    }

    private function shopGet(ShopeeConnection $connection, string $path, array $query): array
    {
        // Access tokens live 4 hours; refresh a little before that
        if (!$connection->access_token_expires_at || $connection->access_token_expires_at->lt(now()->addMinutes(5))) {
            $this->refreshToken($connection);
        }

        $timestamp = time();
        $sign = $this->sign($this->partnerId . $path . $timestamp . $connection->access_token . $connection->shop_id);

        $response = Http::timeout(30)->get($this->baseUrl . $path, $query + [
            'partner_id' => (int) $this->partnerId,
            'timestamp' => $timestamp,
            'access_token' => $connection->access_token,
            'shop_id' => $connection->shop_id,
            'sign' => $sign,
        ]);

        return $this->result($response->json(), $path)['response'] ?? [];
    }

    private function publicPost(string $path, array $body): array
    {
        $timestamp = time();
        $query = http_build_query([
            'partner_id' => (int) $this->partnerId,
            'timestamp' => $timestamp,
            'sign' => $this->sign($this->partnerId . $path . $timestamp),
        ]);

        $response = Http::timeout(30)->post($this->baseUrl . $path . '?' . $query, $body + ['partner_id' => (int) $this->partnerId]);

        return $this->result($response->json(), $path);
    }

    private function result(?array $json, string $path): array
    {
        if ($json === null) {
            throw new \RuntimeException("Shopee {$path}: jawaban tidak terbaca.");
        }
        if (!empty($json['error'])) {
            throw new \RuntimeException("Shopee {$path}: {$json['error']} " . ($json['message'] ?? ''));
        }

        return $json;
    }

    private function sign(string $base): string
    {
        return hash_hmac('sha256', $base, $this->partnerKey);
    }
}
