<?php

declare(strict_types=1);

namespace Shared\Deletion\Infrastructure;

use Prometheus\CollectorRegistry;
use Shared\Deletion\Middleware\MetricsRepositoryInterface;
use Psr\Log\LoggerInterface;
use Prometheus\PushGateway;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Console\ConsoleEvents;

final class PrometheusMetricsRepository implements MetricsRepositoryInterface
{
    /**
     * Локальный буфер в памяти для накопления данных в рамках одного процесса удаления
     */
    private array $buffer = [];

    public function __construct(
        private readonly CollectorRegistry $registry,
        private readonly LoggerInterface $logger,
        private readonly string $pushgatewayUrl // Передается через константу/env (например, 'http://localhost:9091')
    ) {}

    public function addToBuffer(array $metric): void
    {
        $this->buffer[] = $metric;
    }

    public function flushBuffer(): void
    {
        if (empty($this->buffer)) {
            return;
        }

        // 1. Регистрируем или получаем гистограмму для времени выполнения
        // Базовые бакеты (в миллисекундах): 10мс, 50мс, 100мс, 500мс, 1с, 5с...
        $durationHistogram = $this->registry->getOrRegisterHistogram(
            namespace: 'app',
            name: 'deletion_duration_milliseconds',
            help: 'Duration of entity deletion processes',
            labels: ['event', 'target'],
            buckets: [10, 50, 100, 250, 500, 1000, 5000, 10000]
        );

        // 2. Регистрируем или получаем гистограмму для памяти
        // Бакеты в Мегабайтах: 2МБ, 5МБ, 10МБ, 50МБ, 100МБ...
        $memoryHistogram = $this->registry->getOrRegisterHistogram(
            namespace: 'app',
            name: 'deletion_memory_megabytes',
            help: 'Memory used during entity deletion processes',
            labels: ['event', 'target'],
            buckets: [2, 5, 10, 25, 50, 100, 250, 500]
        );

        // 3. Переносим все данные из буфера в локальное хранилище Prometheus (в памяти)
        foreach ($this->buffer as $metric) {
            $labels = [$metric['event'], $metric['target']];

            $durationHistogram->observe($metric['duration_ms'], $labels);
            $memoryHistogram->observe($metric['memory_mb'], $labels);
        }

        // 4. Очищаем локальный буфер
        $this->buffer = [];

        // 5. Отправляем накопленное в Pushgateway одним HTTP-запросом
        try {
            $pusher = new PushGateway($this->pushgatewayUrl);
            // 'deletion_job' — это имя группы метрик, которое появится в Prometheus
            $pusher->push($this->registry, 'deletion_job');
        } catch (\Throwable $e) {
            // Логируем ошибку отправки, чтобы бизнес-логика не падала из-за мониторинга
            $this->logger->error('Не удалось отправить метрики в Prometheus: '.$e->getMessage(), ['error'=>$e->getTraceAsString()]);
        }
    }
}
