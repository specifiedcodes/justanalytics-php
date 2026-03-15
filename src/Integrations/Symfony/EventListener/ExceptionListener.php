<?php

declare(strict_types=1);

namespace JustAnalytics\Integrations\Symfony\EventListener;

use JustAnalytics\Context;
use JustAnalytics\JustAnalytics;
use JustAnalytics\Span;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;

/**
 * Symfony event listener for kernel.exception events.
 *
 * Captures unhandled exceptions and sends them to JustAnalytics.
 * Also sets error status on the active span if one exists.
 *
 * @package JustAnalytics\Integrations\Symfony\EventListener
 */
class ExceptionListener
{
    /**
     * Handle kernel.exception: capture the exception.
     *
     * @param ExceptionEvent $event
     */
    public function onKernelException(ExceptionEvent $event): void
    {
        if (!JustAnalytics::isInitialized()) {
            return;
        }

        $exception = $event->getThrowable();

        // Set error status on active span
        $activeSpan = Context::getActiveSpan();
        if ($activeSpan !== null) {
            $activeSpan->setStatus(Span::STATUS_ERROR, $exception->getMessage());
            $activeSpan->setAttribute('error.type', get_class($exception));
            $activeSpan->setAttribute('error.message', $exception->getMessage());
        }

        // Capture the exception
        JustAnalytics::captureException($exception, [
            'tags' => [
                'error.mechanism' => 'symfony.kernel.exception',
            ],
        ]);
    }
}
