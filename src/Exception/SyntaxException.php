<?php

declare(strict_types=1);

namespace Spiral\Twig\Exception;

use Spiral\Views\Exception\CompileException;
use Twig\Error\SyntaxError;

final class SyntaxException extends CompileException
{
    public static function fromTwig(SyntaxError $error): self
    {
        $exception = new self($error);
        // Without a source the file stays the one the parent constructor took from the Twig error.
        $source = $error->getSourceContext();
        if ($source !== null) {
            $exception->file = $source->getPath();
        }
        $exception->line = $error->getTemplateLine();

        return $exception;
    }
}
