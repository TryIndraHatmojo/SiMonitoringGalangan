<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Throwable;

class CrashLogger
{
    private const string MASK = '********';

    private const int KEEP_DAYS = 14;

    private const array SENSITIVE_KEYS = [
        'password', 'password_confirmation', 'current_password', 'token', '_token',
        'secret', 'code', 'recovery_code', 'two_factor_secret', 'two_factor_recovery_codes',
    ];

    public function __construct(private ?string $directory = null)
    {
        $this->directory ??= storage_path('app/public/crash-logs');
    }

    /**
     * Write one crash entry to the daily text and JSON files; never throws.
     */
    public function report(Throwable $exception, ?Request $request = null): void
    {
        try {
            $entry = $this->entry($exception, $request);

            $this->prepareDirectory();

            $day = now()->format('Y-m-d');
            file_put_contents("{$this->directory}/crash-{$day}.log", $this->text($entry), FILE_APPEND | LOCK_EX);
            file_put_contents(
                "{$this->directory}/crash-{$day}.json",
                json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR)."\n",
                FILE_APPEND | LOCK_EX,
            );

            $this->prune();
        } catch (Throwable) {
            // A failing logger must never trigger a second crash.
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function entry(Throwable $exception, ?Request $request): array
    {
        $previous = $exception->getPrevious();
        $isHttp = $request !== null && ($request->route() !== null || ! app()->runningInConsole());

        return [
            'timestamp' => now()->toIso8601String(),
            'environment' => app()->environment(),
            'exception' => $exception::class,
            'message' => $exception->getMessage(),
            'code' => $exception->getCode(),
            'file' => $this->relative($exception->getFile()),
            'line' => $exception->getLine(),
            'previous' => $previous ? $previous::class.': '.$previous->getMessage() : null,
            'request' => $isHttp ? $this->requestContext($request) : [
                'source' => 'console',
                'command' => implode(' ', $_SERVER['argv'] ?? []),
            ],
            'user' => $isHttp ? $this->userContext($request) : null,
            'input' => $isHttp ? $this->maskInput($request->except(['_method'])) : [],
            'trace' => $this->trace($exception),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function requestContext(Request $request): array
    {
        return [
            'source' => 'http',
            'method' => $request->method(),
            'url' => $request->fullUrl(),
            'route' => $request->route()?->getName(),
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'referer' => $request->headers->get('referer'),
        ];
    }

    /**
     * @return array{id: int|string, name: string, email: string, roles: list<string>}|null
     */
    private function userContext(Request $request): ?array
    {
        $user = $request->user();

        if ($user === null) {
            return null;
        }

        return [
            'id' => $user->getAuthIdentifier(),
            'name' => $user->name ?? '',
            'email' => $user->email ?? '',
            'roles' => method_exists($user, 'getRoleNames') ? $user->getRoleNames()->all() : [],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function maskInput(array $input): array
    {
        foreach ($input as $key => $value) {
            if (is_string($key) && (in_array(strtolower($key), self::SENSITIVE_KEYS, true) || str_starts_with(strtolower($key), 'two_factor'))) {
                $input[$key] = self::MASK;
            } elseif ($value instanceof UploadedFile) {
                $input[$key] = ['file' => $value->getClientOriginalName(), 'size' => $value->getSize()];
            } elseif (is_array($value)) {
                $input[$key] = $this->maskInput($value);
            }
        }

        return $input;
    }

    /**
     * @return list<string>
     */
    private function trace(Throwable $exception): array
    {
        return array_map(function (array $frame, int $index): string {
            $location = isset($frame['file']) ? $this->relative($frame['file']).':'.($frame['line'] ?? 0) : '[internal]';
            $call = ($frame['class'] ?? '').($frame['type'] ?? '').($frame['function'] ?? '');

            return "#{$index} {$location} {$call}()";
        }, $exception->getTrace(), array_keys($exception->getTrace()));
    }

    private function relative(string $path): string
    {
        $base = str_replace('\\', '/', base_path()).'/';

        return str_replace($base, '', str_replace('\\', '/', $path));
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function text(array $entry): string
    {
        $request = $entry['request'];
        $lines = [
            "===== [{$entry['timestamp']}] {$entry['exception']} =====",
            "Environment : {$entry['environment']}",
            "Message     : {$entry['message']}",
            "Location    : {$entry['file']}:{$entry['line']}",
        ];

        if ($entry['previous'] !== null) {
            $lines[] = "Previous    : {$entry['previous']}";
        }

        $lines[] = '';
        $lines[] = '-- Request --';
        foreach (Arr::except($request, ['source']) as $key => $value) {
            $lines[] = ucfirst(str_replace('_', ' ', $key)).' : '.($value ?? '-');
        }
        $lines[] = 'Source : '.$request['source'];

        $user = $entry['user'];
        $lines[] = '';
        $lines[] = '-- User --';
        $lines[] = $user === null
            ? 'Guest'
            : "#{$user['id']} {$user['name']} <{$user['email']}> roles: ".implode(', ', $user['roles']);

        $lines[] = '';
        $lines[] = '-- Input --';
        $lines[] = $entry['input'] === [] ? '(kosong)' : json_encode($entry['input'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);

        $lines[] = '';
        $lines[] = '-- Stack trace --';
        array_push($lines, ...$entry['trace']);

        return implode("\n", $lines)."\n\n";
    }

    private function prepareDirectory(): void
    {
        if (! is_dir($this->directory)) {
            mkdir($this->directory, 0755, true);
        }

        $htaccess = "{$this->directory}/.htaccess";
        if (! is_file($htaccess)) {
            file_put_contents($htaccess, "Require all denied\n");
        }
    }

    private function prune(): void
    {
        $limit = now()->subDays(self::KEEP_DAYS)->getTimestamp();

        foreach (glob("{$this->directory}/crash-*") ?: [] as $file) {
            if (filemtime($file) < $limit) {
                @unlink($file);
            }
        }
    }
}
