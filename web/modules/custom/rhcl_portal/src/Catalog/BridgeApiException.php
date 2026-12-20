<?php

declare(strict_types=1);

namespace Drupal\rhcl_portal\Catalog;

/**
 * Exception thrown when a call to the Portal Provisioning Bridge fails.
 */
class BridgeApiException extends \RuntimeException {

  public function __construct(
    string $message,
    protected int $statusCode = 502,
    protected string $errorCode = 'BRIDGE_ERROR',
    ?\Throwable $previous = NULL,
  ) {
    parent::__construct($message, $statusCode, $previous);
  }

  public function getStatusCode(): int {
    return $this->statusCode;
  }

  public function getErrorCode(): string {
    return $this->errorCode;
  }

}
