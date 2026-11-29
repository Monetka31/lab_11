<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Cache;

final class CachedOfficeRepository extends OfficeRepository
{
    private const VERSIONS = [
        'bookings' => ['bookings', 'report'],
        'workspaces' => ['workspaces', 'bookings', 'report'],
        'employees' => ['bookings'],
    ];

    public function all(): array
    {
        if ($this->table !== 'workspaces') {
            return parent::all();
        }
        return Cache::remember($this->key('workspaces', 'all'), 300, fn () => parent::all());
    }

    public function find(int $id): ?array
    {
        if ($this->table !== 'bookings') {
            return parent::find($id);
        }
        return Cache::remember($this->key('bookings', "item:$id"), 60, fn () => parent::find($id));
    }

    public function search(array $filters, string $query, string $sort, ?int $limit = null): array
    {
        if ($this->table !== 'bookings') {
            return parent::search($filters, $query, $sort, $limit);
        }
        ksort($filters);
        $digest = hash('sha256', json_encode([$filters, $query, $sort, $limit], JSON_THROW_ON_ERROR));
        return Cache::remember($this->key('bookings', "list:$digest"), 60,
            fn () => parent::search($filters, $query, $sort, $limit));
    }

    public function summary(): array
    {
        return Cache::remember($this->key('report', 'summary'), 120, fn () => parent::summary());
    }

    public function add(array $data): array
    {
        $record = parent::add($data);
        $this->invalidate();
        return $record;
    }

    public function update(int $id, array $data): ?array
    {
        $record = parent::update($id, $data);
        if ($record !== null) {
            $this->invalidate();
        }
        return $record;
    }

    public function delete(int $id): bool
    {
        $deleted = parent::delete($id);
        if ($deleted) {
            $this->invalidate();
        }
        return $deleted;
    }

    private function key(string $group, string $part): string
    {
        return $group . ':v' . Cache::version("$group:version") . ':' . $part;
    }

    private function invalidate(): void
    {
        foreach (self::VERSIONS[$this->table] as $group) {
            Cache::bump("$group:version");
        }
    }
}
