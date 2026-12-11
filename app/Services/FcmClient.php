<?php

namespace App\Services;

use App\Models\Subscriber;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class FcmClient
{
    public function send(Subscriber $subscriber, string $title, string $body): void
    {
        $projectId = (string) config('services.fcm.project_id');
        $credentialsPath = (string) config('services.fcm.credentials');

        if ($projectId === '' || $credentialsPath === '' || ! is_readable($credentialsPath)) {
            Log::info('fcm.dry_run', [
                'subscriber_id' => $subscriber->id,
                'device_token' => $subscriber->device_token,
                'title' => $title,
                'body' => $body,
            ]);

            return;
        }

        $credentials = json_decode((string) file_get_contents($credentialsPath), true);
        if (! is_array($credentials) || empty($credentials['client_email']) || empty($credentials['private_key'])) {
            throw new RuntimeException('FCM credentials file is missing client_email or private_key.');
        }

        $tokenUri = $credentials['token_uri'] ?? 'https://oauth2.googleapis.com/token';
        $accessToken = $this->accessToken($credentials['client_email'], $credentials['private_key'], $tokenUri);

        Http::withToken($accessToken)
            ->acceptJson()
            ->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", [
                'message' => [
                    'token' => $subscriber->device_token,
                    'notification' => [
                        'title' => $title,
                        'body' => $body,
                    ],
                ],
            ])
            ->throw();
    }

    private function accessToken(string $clientEmail, string $privateKey, string $tokenUri): string
    {
        $now = time();
        $header = $this->base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $claims = $this->base64Url(json_encode([
            'iss' => $clientEmail,
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => $tokenUri,
            'iat' => $now,
            'exp' => $now + 3600,
        ], JSON_THROW_ON_ERROR));
        $unsigned = $header.'.'.$claims;

        $signature = '';
        $signed = openssl_sign($unsigned, $signature, $privateKey, OPENSSL_ALGO_SHA256);
        if ($signed !== true) {
            throw new RuntimeException('Unable to sign the FCM service-account JWT.');
        }

        $assertion = $unsigned.'.'.$this->base64Url($signature);

        $response = Http::asForm()->post($tokenUri, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $assertion,
        ])->throw();

        $token = $response->json('access_token');
        if (! is_string($token) || $token === '') {
            throw new RuntimeException('FCM token response did not include an access token.');
        }

        return $token;
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
