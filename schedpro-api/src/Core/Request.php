<?php
declare(strict_types=1);

namespace App\Core;

final class Request
{
    /**
     * Creates an immutable HTTP request value.
     * @param array<string, mixed> $query
     * @param array<string, string> $headers
     * @param array<string, mixed> $form
     * @param array<string, mixed> $files
     */
    public function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly array $query,
        private readonly array $headers,
        private readonly string $body,
        private readonly string $ip,
        private readonly array $form = [],
        private readonly array $files = []
    ) {
    }

    /** Builds a request value from the current PHP request globals. */
    public static function fromGlobals(): self
    {
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($key, 5)))));
                $headers[$name] = (string)$value;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['Content-Type'] = (string)$_SERVER['CONTENT_TYPE'];
        }
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $path = is_string($path) ? preg_replace('#^/schedpro-api(?=/|$)#', '', $path) : '/';
        return new self(
            strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            is_string($path) ? $path : '/',
            $_GET,
            $headers,
            (string)file_get_contents('php://input'),
            (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'),
            $_POST,
            $_FILES
        );
    }

    /** Returns the normalized HTTP method. */
    public function method(): string
    {
        return $this->method;
    }

    /** Returns the API-relative request path. */
    public function path(): string
    {
        return $this->path;
    }

    /** Returns a query parameter or null when absent. */
    public function query(string $key): mixed
    {
        return $this->query[$key] ?? null;
    }

    /** @return list<string> Request query parameter names. */
    public function queryKeys(): array
    {
        return array_map('strval', array_keys($this->query));
    }

    /** Returns a normalized request header value. */
    public function header(string $name): ?string
    {
        return $this->headers[$name] ?? null;
    }

    /** @return array<string, mixed> Decodes a JSON object or rejects the body. */
    public function json(): array
    {
        if (preg_match('/^application\/json(?:\s*;|$)/i', $this->header('Content-Type') ?? '') !== 1) {
            throw new \App\Exceptions\ValidationException('Content-Type must be application/json.');
        }
        $decoded = json_decode($this->body);
        if (!is_object($decoded)) {
            throw new \App\Exceptions\ValidationException('Request body must be a JSON object.');
        }
        return get_object_vars($decoded);
    }

    /** Returns the peer IP address from the web server connection. */
    public function ip(): string
    {
        return $this->ip;
    }

    /** Returns the raw request body. */
    public function body(): string
    {
        return $this->body;
    }

    /** @return array<string, mixed> Parsed multipart or urlencoded form fields. */
    public function form(): array
    {
        return $this->form;
    }

    /** @return array<string, mixed> Uploaded file entries from PHP. */
    public function files(): array
    {
        return $this->files;
    }
}
