<?php
declare(strict_types=1);

namespace App;

/** Talks to the Python model service over HTTP. */
final class InferenceClient
{
    public function __construct(private string $baseUrl)
    {
    }

    /**
     * @param array<string, mixed>|null $flow null = health check
     * @return array<string, mixed>
     */
    public function __invoke(?array $flow): array
    {
        $ch = curl_init();
        if ($flow === null) {
            curl_setopt($ch, CURLOPT_URL, $this->baseUrl . '/health');
        } else {
            curl_setopt($ch, CURLOPT_URL, $this->baseUrl . '/predict');
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['records' => [$flow]]));
        }
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $data = is_string($raw) ? json_decode($raw, true) : null;
        if ($status !== 200 || !is_array($data)) {
            throw new \RuntimeException('Model service error');
        }
        return $flow === null ? $data : $data['predictions'][0];
    }
}
