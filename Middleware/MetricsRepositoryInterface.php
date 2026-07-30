<?php

declare(strict_types=1);

namespace Shared\Deletion\Middleware;

interface MetricsRepositoryInterface
{
    /**
     * Добавить метрику во внутренний буфер (в память)
     */
    public function addToBuffer(array $metric): void;

    /**
     * Сохранить все накопленные метрики  и очистить буфер
     */
    public function flushBuffer(): void;
}
