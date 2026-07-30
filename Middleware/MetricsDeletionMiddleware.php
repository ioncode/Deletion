<?php

declare(strict_types=1);

namespace Shared\Deletion\Middleware;

use Psr\Log\LoggerInterface;
use Shared\Deletion\Enum\MetricsEventsEnum;
use Symfony\Component\Stopwatch\Stopwatch;

final class MetricsDeletionMiddleware implements DeletionMiddlewareInterface
{
    public function __construct(private readonly LoggerInterface $logger, private readonly Stopwatch $stopwatch, private readonly MetricsRepositoryInterface $repository) {}

    public function supports(string $entityClass): bool
    {
        return true;
    }

    public function beforeDetachRelations(string $parentClass, string $childClass, array $childIds, array $relation, object $root): void
    {
        $this->stopwatch->start(MetricsEventsEnum::DETACH->value);
    }

    public function afterDetachRelations(string $parentClass, string $childClass, array $childIds, array $relation, object $root): void
    {
        $this->collectMetrics(MetricsEventsEnum::DETACH, $childClass, compact('parentClass', 'childClass', 'childIds', 'relation'));
    }

    public function beforeDeleteChildren(string $childClass, array $childIds, object $root): void
    {
        $this->stopwatch->start(MetricsEventsEnum::DELETE_CHILD->value);
    }

    public function afterDeleteChildren(string $childClass, array $childIds, object $root): void
    {
        $this->collectMetrics(MetricsEventsEnum::DELETE_CHILD, $childClass, compact('childClass', 'childIds'));
    }

    public function beforeDeleteRoot(object $root): void
    {
        $this->stopwatch->start(MetricsEventsEnum::DELETE_ROOT->value);
    }

    public function afterDeleteRoot(object $root): void
    {
        $this->collectMetrics(MetricsEventsEnum::DELETE_ROOT, $root::class, ['class' => $root::class]);
        $this->repository->flushBuffer();
    }

    private function collectMetrics(MetricsEventsEnum $section, string $contextKey, array $context): void
    {
        if ($this->stopwatch->isStarted($section->value)) {
            $event = $this->stopwatch->stop($section->value);

            $this->repository->addToBuffer([
                'event' => $section->value,
                'target'      => $contextKey,
                'duration_ms' => $event->getDuration(),
                'memory_mb'   => $event->getMemory() / 1024 / 1024,
                'created_at'  => date('Y-m-d H:i:s'),
            ]);
        } else {
            $this->logger->error($section->value . ' metrics not collected: missing start token', $context);
        }
    }

    #[AsEventListener(event: KernelEvents::RESPONSE, priority: -100)]
    public function onKernelResponse(): void
    {
        $this->repository->flushBuffer();
    }

    #[AsEventListener(event: ConsoleEvents::TERMINATE, priority: -100)]
    public function onConsoleTerminate(): void
    {
        $this->repository->flushBuffer();
    }
}
