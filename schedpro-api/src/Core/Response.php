<?php
declare(strict_types=1);

namespace App\Core;

final class Response
{
    private ?array $binary = null;

    /**
     * Creates an immutable response envelope.
     * @param array<string, mixed>|list<mixed>|null $data
     */
    public function __construct(
        private readonly bool $success,
        private readonly mixed $data = null,
        private readonly string $message = '',
        private readonly int $status = 200
    ) {
    }

    /**
     * Builds a successful JSON response.
     * @param array<string, mixed>|list<mixed>|null $data
     */
    public static function success(mixed $data = null, string $message = '', int $status = 200): self
    {
        return new self(true, $data, $message, $status);
    }

    /** Sends the JSON envelope and HTTP status. */
    public function send(): void
    {
        http_response_code($this->status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        if ($this->status === 204) {
            return;
        }
        if ($this->binary !== null) {
            [$contents, $mimeType, $filename, $inline] = $this->binary;
            header('Content-Type: ' . $mimeType);
            header('Content-Length: ' . strlen($contents));
            header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . rawurlencode($filename) . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
            header('X-Content-Type-Options: nosniff');
            echo $contents;
            return;
        }
        echo json_encode(
            ['success' => $this->success, 'data' => $this->data, 'message' => $this->message],
            JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
        );
    }

    /** @return self An empty successful preflight response. */
    public static function noContent(): self
    {
        return new self(true, null, '', 204);
    }

    /** Builds a generic error response. */
    public static function failure(string $message, int $status): self
    {
        return new self(false, null, $message, $status);
    }

    /** Builds a private file response with safe download headers. */
    public static function file(string $contents, string $mimeType, string $filename, bool $inline = false): self
    {
        $response = new self(true, null, '', 200);
        $response->binary = [$contents, $mimeType, $filename, $inline];
        return $response;
    }
}
