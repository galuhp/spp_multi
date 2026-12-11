<?php

namespace App\Models;

use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

#[Fillable([
    'user_id',
    'tenant_id',
    'event',
    'ip_address',
    'method',
    'path',
    'status_code',
    'browser',
    'platform',
    'user_agent',
    'metadata',
    'created_at',
])]
class ClientAccessLog extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    public const EVENT_LOGIN = 'auth.login';

    public const EVENT_LOGOUT = 'auth.logout';

    public const EVENT_LOGIN_FAILED = 'auth.login_failed';

    public const EVENT_PRINT = 'print.dokumen';

    public const EVENT_EXPORT = 'export.berkas';

    public const EVENT_WEBHOOK_PAYMENT = 'webhook.payment';

    public const EVENT_WEBHOOK_DOKU = 'webhook.doku';

    /**
     * @var array<string, string>
     */
    public const EVENT_LABELS = [
        self::EVENT_LOGIN => 'Login Berhasil',
        self::EVENT_LOGOUT => 'Logout',
        self::EVENT_LOGIN_FAILED => 'Gagal Login',
        self::EVENT_PRINT => 'Cetak Dokumen',
        self::EVENT_EXPORT => 'Ekspor / Unduh Berkas',
        self::EVENT_WEBHOOK_PAYMENT => 'Webhook Payment Gateway',
        self::EVENT_WEBHOOK_DOKU => 'Webhook DOKU',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status_code' => 'integer',
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<=', now()->subDays(90));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function eventLabel(): string
    {
        return self::EVENT_LABELS[$this->event] ?? $this->event;
    }

    public function eventColor(): string
    {
        return match ($this->event) {
            self::EVENT_LOGIN => 'success',
            self::EVENT_LOGIN_FAILED => 'danger',
            self::EVENT_LOGOUT => 'gray',
            self::EVENT_PRINT, self::EVENT_EXPORT => 'info',
            self::EVENT_WEBHOOK_PAYMENT, self::EVENT_WEBHOOK_DOKU => 'warning',
            default => 'gray',
        };
    }

    /**
     * Record a client access log entry safely from an HTTP request or auth event.
     *
     * @param  array<string, mixed>  $metadata
     */
    public static function record(
        string $event,
        ?Request $request = null,
        array $metadata = [],
        ?int $userId = null,
        ?int $tenantId = null,
        ?int $statusCode = null,
    ): self {
        $req = $request ?? request();
        $userAgent = $req ? Str::limit((string) $req->userAgent(), 1000, '') : null;
        $parsedUa = self::parseUserAgent($userAgent);
        $resolvedUserId = $userId ?? auth()->id();
        $resolvedTenantId = $tenantId ?? TenantContext::id();
        $path = $req ? Str::limit('/'.ltrim($req->path(), '/'), 255, '') : null;

        return static::query()->create([
            'user_id' => $resolvedUserId,
            'tenant_id' => $resolvedTenantId,
            'event' => $event,
            'ip_address' => self::resolveClientIp($req),
            'method' => $req ? strtoupper($req->method()) : null,
            'path' => $path,
            'status_code' => $statusCode,
            'browser' => $parsedUa['browser'],
            'platform' => $parsedUa['platform'],
            'user_agent' => $userAgent !== '' ? $userAgent : null,
            'metadata' => $metadata === [] ? null : $metadata,
            'created_at' => now(),
        ]);
    }

    /**
     * Resolve the real client IP, prioritizing Cloudflare and proxy headers.
     */
    public static function resolveClientIp(?Request $request): string
    {
        if (! $request) {
            return '0.0.0.0';
        }

        $cfIp = trim((string) $request->header('CF-Connecting-IP', ''));
        if ($cfIp !== '' && filter_var($cfIp, FILTER_VALIDATE_IP)) {
            return $cfIp;
        }

        $forwardedFor = trim((string) $request->header('X-Forwarded-For', ''));
        if ($forwardedFor !== '') {
            $firstIp = trim(explode(',', $forwardedFor)[0]);
            if ($firstIp !== '' && filter_var($firstIp, FILTER_VALIDATE_IP)) {
                return $firstIp;
            }
        }

        return (string) ($request->ip() ?: '0.0.0.0');
    }

    /**
     * Parse basic browser and OS platform labels from a User-Agent string.
     *
     * @return array{browser: string, platform: string}
     */
    public static function parseUserAgent(?string $userAgent): array
    {
        $ua = (string) $userAgent;

        if ($ua === '') {
            return ['browser' => 'Unknown', 'platform' => 'Unknown'];
        }

        $browser = match (true) {
            str_contains($ua, 'Edg/') || str_contains($ua, 'Edge/') => 'Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'Chrome/') || str_contains($ua, 'CriOS/') => 'Chrome',
            str_contains($ua, 'Firefox/') || str_contains($ua, 'FxiOS/') => 'Firefox',
            str_contains($ua, 'Safari/') && ! str_contains($ua, 'Chrome/') => 'Safari',
            str_contains($ua, 'curl/') => 'cURL',
            str_contains($ua, 'PostmanRuntime/') => 'Postman',
            str_contains(strtolower($ua), 'bot') || str_contains(strtolower($ua), 'crawler') => 'Bot',
            default => 'Lainnya',
        };

        $platform = match (true) {
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Macintosh') || str_contains($ua, 'Mac OS') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'Lainnya',
        };

        return [
            'browser' => $browser,
            'platform' => $platform,
        ];
    }
}
