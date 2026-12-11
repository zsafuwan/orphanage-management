<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class BillplzService
{
    public function isSandbox(): bool
    {
        return (bool) config('services.billplz.sandbox', true);
    }

    public function isConfigured(): bool
    {
        return $this->apiKey() !== '' && $this->collectionId() !== '';
    }

    public function apiKey(): string
    {
        return trim((string) config('services.billplz.api_key', ''));
    }

    public function collectionId(): string
    {
        return trim((string) config('services.billplz.collection_id', ''));
    }

    public function xSignatureKey(): string
    {
        return trim((string) config('services.billplz.x_signature_key', ''));
    }

    public function baseUrl(): string
    {
        return $this->isSandbox()
            ? 'https://www.billplz-sandbox.com/api/v3'
            : 'https://www.billplz.com/api/v3';
    }

    public function createBill(array $params): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Billplz API credentials are not configured.');
        }

        $payload = array_filter([
            'collection_id' => $this->collectionId(),
            'email' => $params['email'] ?? null,
            'mobile' => ! empty($params['mobile']) ? $params['mobile'] : null,
            'name' => mb_substr(trim((string) ($params['name'] ?? 'HopeHaven Donor')), 0, 255),
            'amount' => (int) ($params['amount'] ?? 0),
            'callback_url' => $params['callback_url'] ?? null,
            'redirect_url' => $params['redirect_url'] ?? null,
            'description' => mb_substr(trim((string) ($params['description'] ?? 'HopeHaven Orphanage Donation')), 0, 200),
            'reference_1_label' => mb_substr(trim((string) ($params['reference_1_label'] ?? 'Fund')), 0, 20),
            'reference_1' => mb_substr(trim((string) ($params['reference_1'] ?? $params['fund'] ?? 'General Orphanage Welfare Fund')), 0, 120),
            'reference_2_label' => mb_substr(trim((string) ($params['reference_2_label'] ?? 'Orphanage_Id')), 0, 20),
            'reference_2' => mb_substr(trim((string) ($params['reference_2'] ?? $params['orphanage_id'] ?? '1')), 0, 120),
        ], fn ($value) => $value !== null && $value !== '');

        $response = Http::withBasicAuth($this->apiKey(), '')
            ->asForm()
            ->timeout(15)
            ->post($this->baseUrl().'/bills', $payload);

        $json = $response->json();

        if (! $response->successful() || ! is_array($json) || empty($json['url'])) {
            $errorMsg = $this->extractErrorMessage($json, $response->status());
            throw new RuntimeException($errorMsg);
        }

        return $json;
    }

    public function getBill(string $billId): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Billplz API credentials are not configured.');
        }

        $cleanId = trim($billId);
        if ($cleanId === '') {
            throw new RuntimeException('Missing Billplz bill identifier.');
        }

        $response = Http::withBasicAuth($this->apiKey(), '')
            ->timeout(15)
            ->get($this->baseUrl().'/bills/'.rawurlencode($cleanId));

        $json = $response->json();

        if (! $response->successful() || ! is_array($json) || empty($json['id'])) {
            $errorMsg = $this->extractErrorMessage($json, $response->status());
            throw new RuntimeException($errorMsg);
        }

        return $json;
    }

    public function verifyCallbackSignature(array $payload): bool
    {
        $key = $this->xSignatureKey();
        if ($key === '') {
            return true;
        }

        if (empty($payload['x_signature']) || ! is_string($payload['x_signature'])) {
            return false;
        }

        $provided = $payload['x_signature'];
        unset($payload['x_signature']);

        $parts = [];
        foreach ($payload as $k => $v) {
            if (is_array($v)) {
                continue;
            }
            $parts[(string) $k] = (string) $k.(string) $v;
        }

        uksort($parts, 'strcasecmp');
        $source = implode('|', array_values($parts));
        $computed = hash_hmac('sha256', $source, $key);

        return hash_equals($computed, $provided);
    }

    public function verifyRedirectSignature(array $billplzQuery): bool
    {
        $key = $this->xSignatureKey();
        if ($key === '') {
            return true;
        }

        if (empty($billplzQuery['x_signature']) || ! is_string($billplzQuery['x_signature'])) {
            return false;
        }

        $provided = $billplzQuery['x_signature'];
        unset($billplzQuery['x_signature']);

        $parts = [];
        foreach ($billplzQuery as $k => $v) {
            if (is_array($v)) {
                continue;
            }
            $parts['billplz'.(string) $k] = 'billplz'.(string) $k.(string) $v;
        }

        uksort($parts, 'strcasecmp');
        $source = implode('|', array_values($parts));
        $computed = hash_hmac('sha256', $source, $key);

        return hash_equals($computed, $provided);
    }

    private function extractErrorMessage(mixed $json, int $status): string
    {
        if (is_array($json)) {
            if (isset($json['error']['message'])) {
                $msg = $json['error']['message'];

                return is_array($msg) ? implode('; ', $msg) : (string) $msg;
            }
            if (isset($json['message'])) {
                return (string) $json['message'];
            }
        }

        return "Billplz API request failed (HTTP {$status}).";
    }
}
