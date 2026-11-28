<?php

declare(strict_types=1);

namespace Embryo\Bank\Http;

use Embryo\Bank\Token;
use InvalidArgumentException;

/**
 * One request to a bank API.
 *
 * Bank APIs (Fio included) often carry the token inside the URL, so the
 * request knows its token and masks it whenever it is printed.
 */
final readonly class HttpRequest
{
    /**
     * @param  array<string, string>  $fields  multipart form fields (POST only)
     * @param  array<string, UploadedFile>  $files  multipart file parts (POST only)
     */
    private function __construct(
        public string $method,
        public string $url,
        public Token $token,
        public array $fields = [],
        public array $files = [],
    ) {
        if (! str_starts_with($url, 'https://')) {
            throw new InvalidArgumentException('Bank requests must use HTTPS.');
        }
    }

    public static function get(string $url, Token $token): self
    {
        return new self('GET', $url, $token);
    }

    /**
     * A multipart/form-data POST. The token is passed separately so it can
     * be masked; put it into $fields yourself if the API expects it there.
     *
     * @param  array<string, string>  $fields
     * @param  array<string, UploadedFile>  $files
     */
    public static function postMultipart(string $url, Token $token, array $fields, array $files = []): self
    {
        return new self('POST', $url, $token, $fields, $files);
    }

    public function maskedUrl(): string
    {
        return $this->token->maskIn($this->url);
    }

    public function __debugInfo(): array
    {
        return [
            'method' => $this->method,
            'url' => $this->maskedUrl(),
            'fields' => array_map(fn (string $value) => $this->token->maskIn($value), $this->fields),
            'files' => array_keys($this->files),
        ];
    }
}
