<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

class DebugInspectorController extends Controller
{
    public function index()
    {
        $logPath = storage_path('logs/laravel.log');
        $logLines = [];$logSizeKb = 0;

        if (File::exists($logPath)) {
            $logSizeKb = round(File::size($logPath) / 1024, 2);
            $content = File::get($logPath);
            $allLines = preg_split("/\r\n\vert{}\n\vert{}\r/", $content);
            $logLines = array_slice($allLines, -250);
        }

        $dbStatus = 'Connected';
        try {
            DB::connection()->getPdo();
        } catch (\Throwable $e) {
            $dbStatus = 'Error: ' .$e->getMessage();
        }

        $r2Status = 'Not configured';
        try {
            $r2Config = config('filesystems.disks.r2');
            if (!empty($r2Config['bucket']) && !empty($r2Config['endpoint'])) {
                Storage::disk('r2')->files('');
                $r2Status = 'OK (' .$r2Config['bucket'] . ')';
            }
        } catch (\Throwable $e) {
            $r2Status = 'Error: ' .$e->getMessage();
        }

        return view('debug.inspector', [
            'appEnv'     => config('app.env'),
            'appDebug'   => config('app.debug') ? 'true' : 'false',
            'phpVersion' => PHP_VERSION,
            'dbStatus'   => $dbStatus,
            'r2Status'   => $r2Status,
            'logSizeKb'  => $logSizeKb,
            'logText'    => implode("\n", $logLines),
        ]);
    }

    public function runRequest(Request $request)
    {
        $validated =$request->validate([
            'method'  => 'required|in:GET,POST,PUT,PATCH,DELETE',
            'uri'     => 'required|string|max:255',
            'payload' => 'nullable|string',
        ]);

        $uri = '/' . ltrim($validated['uri'], '/');$method = strtoupper($validated['method']);$payloadArray = [];

        if (!empty($validated['payload'])) {
            $decodedPayload = json_decode($validated['payload'], true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($decodedPayload)) {
                return response()->json([
                    'ok'      => false,
                    'message' => 'Format JSON payload tidak valid: ' . json_last_error_msg(),
                ], 422);
            }
            $payloadArray =$decodedPayload;
        }

        try {
            $subRequest = Request::create($uri,
                $method,$method === 'GET' ? $payloadArray : [],$request->cookies->all(),
                [],
                $request->server->all()
            );

            if ($request->user()) {
                $subRequest->setUserResolver(fn () =>$request->user());
            }

            if ($method !== 'GET') {$subRequest->initialize(
                    [],
                    [],
                    [],
                    $request->cookies->all(),
                    [],
                    $request->server->all(),
                    json_encode($payloadArray)
                );
                $subRequest->headers->set('Content-Type', 'application/json');
                $subRequest->headers->set('Accept', 'application/json');$subRequest->headers->set('X-Requested-With', 'XMLHttpRequest');
            } else {
                $subRequest->headers->set('Accept', 'application/json');$subRequest->headers->set('X-Requested-With', 'XMLHttpRequest');
            }

            $response = Route::dispatch($subRequest);$rawBody = $response->getContent();$decodedJson = json_decode($rawBody, true);$isJson = json_last_error() === JSON_ERROR_NONE;

            return response()->json([
                'ok'          => $response->getStatusCode() >= 200 && $response->getStatusCode() < 300, 'status'      =>$response->getStatusCode(),
                'is_json'     => $isJson,
                'json_pretty' => $isJson ? json_encode($decodedJson, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                'raw_body'    => mb_substr((string) $rawBody, 0, 50000), ]); } catch (\Throwable$e) {
            return response()->json([
                'ok'      => false,
                'status'  => 500,
                'is_json' => false,
                'message' => $e->getMessage(),
                'trace'   => config('app.debug') ? $e->getTraceAsString() : null,
            ], 500);
        }
    }

    public function clearLog()
    {
        $logPath = storage_path('logs/laravel.log');
        if (File::exists($logPath)) {
            File::put($logPath, '');
        }

        return redirect()->route('debug.inspector')->with('success', 'laravel.log berhasil dikosongkan.');
    }
}
