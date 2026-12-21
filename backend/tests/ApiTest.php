<?php
declare(strict_types=1);

namespace Tests;

use App\Api;
use App\Db;
use PHPUnit\Framework\TestCase;

final class ApiTest extends TestCase
{
    private Api $api;

    protected function setUp(): void
    {
        // fake model service: always answers "Attack"
        $fake = fn (?array $flow): array => $flow === null
            ? ['status' => 'ok']
            : ['label' => 1, 'class' => 'Attack', 'confidence' => 0.9, 'probabilities' => ['Normal' => 0.1, 'Attack' => 0.9]];
        $this->api = new Api(Db::connect(':memory:'), $fake);
    }

    private function loginToken(): string
    {
        $creds = ['email' => 'a@b.com', 'password' => 'secret1'];
        $this->api->handle('POST', '/api/register', $creds);
        return $this->api->handle('POST', '/api/login', $creds)[1]['token'];
    }

    public function testHealth(): void
    {
        [$status, $body] = $this->api->handle('GET', '/api/health');
        $this->assertSame(200, $status);
        $this->assertSame('ok', $body['inference']);
    }

    public function testRegisterAndLogin(): void
    {
        $creds = ['email' => 'a@b.com', 'password' => 'secret1'];
        $this->assertSame(201, $this->api->handle('POST', '/api/register', $creds)[0]);
        $this->assertSame(409, $this->api->handle('POST', '/api/register', $creds)[0]);
        $this->assertSame(200, $this->api->handle('POST', '/api/login', $creds)[0]);
        $this->assertSame(401, $this->api->handle('POST', '/api/login', ['email' => 'a@b.com', 'password' => 'bad'])[0]);
    }

    public function testPredictNeedsLogin(): void
    {
        $this->assertSame(401, $this->api->handle('POST', '/api/predict', ['proto' => 'tcp', 'state' => 'FIN'])[0]);
    }

    public function testPredictValidation(): void
    {
        $token = $this->loginToken();
        $this->assertSame(422, $this->api->handle('POST', '/api/predict', ['proto' => 'tcp'], $token)[0]);
        $this->assertSame(422, $this->api->handle('POST', '/api/predict', ['proto' => 'tcp', 'state' => 'FIN', 'dur' => 'abc'], $token)[0]);
    }

    public function testPredictAndHistory(): void
    {
        $token = $this->loginToken();
        [$status, $result] = $this->api->handle('POST', '/api/predict', ['proto' => 'tcp', 'state' => 'FIN', 'dur' => 0.12], $token);
        $this->assertSame(200, $status);
        $this->assertSame('Attack', $result['class']);

        [, $list] = $this->api->handle('GET', '/api/history', [], $token);
        $this->assertCount(1, $list);

        [$status, $detail] = $this->api->handle('GET', '/api/history/' . $result['id'], [], $token);
        $this->assertSame(200, $status);
        $this->assertSame('tcp', $detail['input']['proto']);
        $this->assertSame(404, $this->api->handle('GET', '/api/history/999', [], $token)[0]);
    }
}
