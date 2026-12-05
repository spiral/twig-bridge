<?php

declare(strict_types=1);

namespace Spiral\Twig\Tests\Acceptance\Fixture;

use Spiral\Views\ContextInterface;
use Spiral\Views\ProcessorInterface;
use Spiral\Views\ViewSource;

/**
 * Uppercases the template text outside `{{ ... }}`.
 */
final class UppercaseProcessor implements ProcessorInterface
{
    public function process(ViewSource $source, ContextInterface $context): ViewSource
    {
        $parts = \preg_split('/({{.*?}})/s', $source->getCode(), flags: \PREG_SPLIT_DELIM_CAPTURE);
        foreach ($parts as $i => $part) {
            $parts[$i] = $i % 2 === 0 ? \strtoupper($part) : $part;
        }

        return $source->withCode(\implode('', $parts));
    }
}
