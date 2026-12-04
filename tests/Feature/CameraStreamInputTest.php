<?php

namespace Tests\Feature;

use App\Http\Controllers\CameraController;
use App\Models\Camera;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CameraStreamInputTest extends TestCase
{
    private function normalize(array $input): Request
    {
        $request = Request::create('/cameras', 'POST', $input);
        (new \ReflectionMethod(CameraController::class, 'normalizeStreamInput'))->invoke(new CameraController, $request);

        return $request;
    }

    public static function addresses(): array
    {
        $ngrok = 'https://a-very-long-generated-subdomain-1234567890.ngrok-free.app';

        return [
            'long ngrok link' => [$ngrok.'/video', '', $ngrok.'/video'],
            'ngrok link plus path' => [$ngrok, '/video', $ngrok.'/video'],
            'host without scheme' => [substr($ngrok, 8).'/video', '', $ngrok.'/video'],
            'long host only' => [substr($ngrok, 8), '/video', $ngrok.'/video'],
            'local address' => ['192.168.1.16:8080/video', '', 'http://192.168.1.16:8080/video'],
            'full-width colon' => ['192.168.1.16：8080/video', '', 'http://192.168.1.16:8080/video'],
            'existing full stream url wins' => [$ngrok, $ngrok.'/video', $ngrok.'/video'],
        ];
    }

    #[DataProvider('addresses')]
    public function test_full_address_in_ip_field_becomes_custom_stream(string $ip, string $path, string $expected): void
    {
        $request = $this->normalize(['ip_address' => $ip, 'port' => 80, 'stream_url' => $path, 'stream_type' => 'webcam']);

        $this->assertSame([null, null, 'custom', $expected], [$request->input('ip_address'), $request->input('port'),
            $request->input('stream_type'), $request->input('stream_url')]);

        $camera = new Camera($request->only('ip_address', 'port', 'stream_type', 'stream_url'));
        $this->assertTrue($camera->hasStream());
        $this->assertSame($expected, $camera->getStreamUrl());
    }

    public function test_other_input_is_unchanged(): void
    {
        foreach (['192.168.1.16', '2001:db8::1', '', str_repeat('x', 60)] as $ip) {
            $input = ['ip_address' => $ip, 'port' => 8080, 'stream_url' => '/live', 'stream_type' => 'mjpeg'];
            $this->assertSame($input, $this->normalize($input)->all());
        }
        $webcam = ['ip_address' => '', 'stream_url' => '0', 'stream_type' => 'webcam'];
        $this->assertSame($webcam, $this->normalize($webcam)->all());
        $bad = ['ip_address' => ['x'], 'stream_type' => 'mjpeg'];
        $this->assertSame($bad, $this->normalize($bad)->all());
    }

    public function test_camera_without_any_source_has_no_stream(): void
    {
        $this->assertFalse((new Camera(['stream_type' => 'mjpeg', 'stream_url' => '/live']))->hasStream());
    }
}
