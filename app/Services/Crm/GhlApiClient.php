<?php

namespace App\Services\Crm;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GhlApiClient
{
    public const BASE_URL = 'https://services.leadconnectorhq.com';
    public const API_VERSION = '2021-07-28';

    /**
     * Build standard authenticated GHL v2 HTTP client.
     */
    protected function client(string $token)
    {
        return Http::baseUrl(self::BASE_URL)
            ->withToken(trim($token))
            ->withHeaders([
                'Version' => self::API_VERSION,
                'Accept'  => 'application/json',
            ])
            ->timeout(15);
    }

    /**
     * Verify a GHL Private Integration token against a Location ID.
     */
    public function verifyLocation(string $token, string $locationId): array
    {
        try {
            $response = $this->client($token)->get('/locations/' . urlencode(trim($locationId)));

            if (!$response->successful()) {
                return [
                    'success' => false,
                    'message' => $this->extractError($response->json(), $response->status(), 'Failed to verify GoHighLevel location.'),
                ];
            }

            $body = $response->json() ?? [];
            $location = $body['location'] ?? $body;

            return [
                'success'  => true,
                'location' => [
                    'id'      => $location['id'] ?? $locationId,
                    'name'    => $location['name'] ?? ($location['companyName'] ?? 'Connected Location'),
                    'email'   => $location['email'] ?? null,
                    'phone'   => $location['phone'] ?? null,
                    'address' => $location['address'] ?? null,
                    'timezone'=> $location['timezone'] ?? null,
                ],
            ];
        } catch (\Throwable $e) {
            Log::warning('GHL verifyLocation error: ' . $e->getMessage());

            return [
                'success' => false,
                'message' => 'Could not connect to GoHighLevel API: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Fetch all opportunity pipelines and stages for a GHL location.
     */
    public function getPipelines(string $token, string $locationId): array
    {
        try {
            $response = $this->client($token)->get('/opportunities/pipelines', [
                'locationId' => trim($locationId),
            ]);

            if (!$response->successful()) {
                return [
                    'success'   => false,
                    'pipelines' => [],
                    'message'   => $this->extractError($response->json(), $response->status(), 'Unable to retrieve pipelines from GoHighLevel.'),
                ];
            }

            $rawPipelines = $response->json('pipelines') ?? [];
            $normalized = [];

            foreach ($rawPipelines as $pipeline) {
                $stages = [];
                foreach (($pipeline['stages'] ?? []) as $stage) {
                    $stages[] = [
                        'id'       => (string) ($stage['id'] ?? ''),
                        'name'     => (string) ($stage['name'] ?? 'Unnamed Stage'),
                        'position' => (int) ($stage['position'] ?? 0),
                    ];
                }

                usort($stages, fn ($a, $b) => $a['position'] <=> $b['position']);

                $normalized[] = [
                    'id'     => (string) ($pipeline['id'] ?? ''),
                    'name'   => (string) ($pipeline['name'] ?? 'Unnamed Pipeline'),
                    'stages' => $stages,
                ];
            }

            return [
                'success'   => true,
                'pipelines' => $normalized,
            ];
        } catch (\Throwable $e) {
            Log::warning('GHL getPipelines error: ' . $e->getMessage());

            return [
                'success'   => false,
                'pipelines' => [],
                'message'   => 'Could not load GHL pipelines: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Retrieve a single GHL opportunity by ID.
     */
    public function getOpportunity(string $token, string $opportunityId): array
    {
        try {
            $response = $this->client($token)->get('/opportunities/' . urlencode(trim($opportunityId)));

            if (!$response->successful()) {
                return [
                    'success' => false,
                    'message' => $this->extractError($response->json(), $response->status(), 'Failed to fetch opportunity from GoHighLevel.'),
                ];
            }

            $body = $response->json() ?? [];
            $opportunity = $body['opportunity'] ?? $body;

            return [
                'success'     => true,
                'opportunity' => $opportunity,
            ];
        } catch (\Throwable $e) {
            Log::warning('GHL getOpportunity error: ' . $e->getMessage());

            return [
                'success' => false,
                'message' => 'Error fetching GHL opportunity: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Retrieve a single GHL contact by ID.
     */
    public function getContact(string $token, string $contactId): array
    {
        try {
            $response = $this->client($token)->get('/contacts/' . urlencode(trim($contactId)));

            if (!$response->successful()) {
                return [
                    'success' => false,
                    'message' => $this->extractError($response->json(), $response->status(), 'Failed to fetch contact from GoHighLevel.'),
                ];
            }

            $body = $response->json() ?? [];
            $contact = $body['contact'] ?? $body;

            return [
                'success' => true,
                'contact' => $contact,
            ];
        } catch (\Throwable $e) {
            Log::warning('GHL getContact error: ' . $e->getMessage());

            return [
                'success' => false,
                'message' => 'Error fetching GHL contact: ' . $e->getMessage(),
            ];
        }
    }

    protected function extractError(?array $json, int $status, string $fallback): string
    {
        if (is_array($json)) {
            if (!empty($json['message']) && is_string($json['message'])) {
                return "{$json['message']} (HTTP {$status})";
            }
            if (!empty($json['msg']) && is_string($json['msg'])) {
                return "{$json['msg']} (HTTP {$status})";
            }
            if (!empty($json['error']) && is_string($json['error'])) {
                return "{$json['error']} (HTTP {$status})";
            }
        }

        return "{$fallback} (HTTP {$status})";
    }
}
