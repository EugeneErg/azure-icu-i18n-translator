<?php

declare(strict_types=1);

namespace EugeneErg\AzureIcuI18nTranslator\Exceptions;

use RuntimeException;

/**
 * Azure Translator could not be reached or refused: a network error or an HTTP error status, its code the status.
 */
final class TransportException extends RuntimeException implements AzureExceptionInterface
{
}
