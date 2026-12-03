<?php

declare(strict_types=1);

namespace EugeneErg\AzureIcuI18nTranslator\Exceptions;

use RuntimeException;

/**
 * Azure Translator answered something this package does not understand.
 */
final class InvalidResponseException extends RuntimeException implements AzureExceptionInterface
{
}
