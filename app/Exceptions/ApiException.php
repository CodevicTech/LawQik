<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class ApiException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        string $message,
        public readonly string $errorCode = 'API_ERROR',
        public readonly int $status = 400,
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }

    public static function badRequest(string $message = 'Bad request.', string $code = 'BAD_REQUEST', array $details = []): self
    {
        return new self($message, $code, 400, $details);
    }

    public static function unauthorized(string $message = 'Authentication required.'): self
    {
        return new self($message, 'UNAUTHENTICATED', 401);
    }

    public static function forbidden(string $message = 'You are not allowed to perform this action.'): self
    {
        return new self($message, 'FORBIDDEN', 403);
    }

    public static function notFound(string $message = 'Resource not found.'): self
    {
        return new self($message, 'NOT_FOUND', 404);
    }

    public static function conflict(string $message = 'The request conflicts with current state.', string $code = 'CONFLICT'): self
    {
        return new self($message, $code, 409);
    }

    public static function validation(string $message = 'The given data was invalid.', array $details = []): self
    {
        return new self($message, 'VALIDATION_FAILED', 422, $details);
    }

    public static function unavailable(string $message = 'Service temporarily unavailable.', string $code = 'SERVICE_UNAVAILABLE'): self
    {
        return new self($message, $code, 503);
    }
}
