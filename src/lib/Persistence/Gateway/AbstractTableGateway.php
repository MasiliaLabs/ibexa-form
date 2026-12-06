<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Persistence\Gateway;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Ibexa\Contracts\CoreSearch\Values\Query\Criterion\CriterionInterface;

/**
 * One table of the package, read and written with DBAL. The columns are named once here; the criteria and the sort clauses of a query
 * (the contracts of ibexa/core-search) may name only those.
 *
 * @internal
 */
abstract class AbstractTableGateway
{
    private readonly CriterionTranslator $translator;

    public function __construct(protected readonly Connection $connection)
    {
        $this->translator = new CriterionTranslator(static::columns());
    }

    abstract protected static function table(): string;

    /** @return array<string, ParameterType::*> */
    abstract protected static function columns(): array;

    /**
     * @param array<string, mixed> $data The columns, without `id`
     *
     * @return int The id of the new row
     */
    public function insert(array $data): int
    {
        $types = [];
        foreach (array_keys($data) as $column) {
            $types[$column] = static::columns()[$column] ?? ParameterType::STRING;
        }
        $this->connection->insert(static::table(), $data, $types);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @param iterable<object> $order Sort clauses of ibexa/core-search
     *
     * @return list<array<string, mixed>>
     */
    public function findBy(?CriterionInterface $criterion = null, iterable $order = [], ?int $limit = null, ?int $offset = null): array
    {
        $query = $this->connection->createQueryBuilder()->select('*')->from(static::table());
        $this->translator->where($query, $criterion);
        $this->translator->order($query, $order);
        if ($limit !== null) {
            $query->setMaxResults($limit);
        }
        if ($offset !== null && $offset > 0) {
            $query->setFirstResult($offset);
        }

        return $query->executeQuery()->fetchAllAssociative();
    }

    public function countBy(?CriterionInterface $criterion = null): int
    {
        $query = $this->connection->createQueryBuilder()->select('COUNT(*)')->from(static::table());
        $this->translator->where($query, $criterion);

        return (int) $query->executeQuery()->fetchOne();
    }

    public function countAll(): int
    {
        return $this->countBy();
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        $row = $this->connection->createQueryBuilder()->select('*')->from(static::table())->where('id = :id')->setParameter('id', $id, ParameterType::INTEGER)->executeQuery()->fetchAssociative();

        return $row === false ? null : $row;
    }
}
