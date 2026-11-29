<?php

namespace App\Api\Filter;

use ApiPlatform\Doctrine\Orm\Filter\FilterInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\BackwardCompatibleFilterDescriptionTrait;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ParameterNotFound;
use Doctrine\ORM\QueryBuilder;

/**
 * `facet_filter[]=<field>,<op>,<v1|v2|...>`: one WHERE IN per selected facet.
 * An empty value list matches NULL. Used through #[QueryParameter(key: 'facet_filter', filter: 'kpa.<entity>.facets')].
 */
final class FacetsFieldSearchFilter implements FilterInterface
{
    use BackwardCompatibleFilterDescriptionTrait;

    /**
     * @param array<string, mixed>|null $properties the facet fields this filter accepts
     */
    public function __construct(private readonly ?array $properties = null)
    {
    }

    public function apply(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        $parameter = $context['parameter'] ?? null;
        $value = $parameter?->getValue();
        if ($value === null || $value instanceof ParameterNotFound) {
            return;
        }

        $allowed = $parameter->getProperties() ?? array_keys($this->properties ?? []);

        foreach ((array) $value as $filter) {
            $parts = explode(',', (string) $filter, 3);
            if (count($parts) < 3) {
                continue;
            }

            [$field, , $rawValues] = $parts;
            if (!in_array($field, $allowed, true)) {
                continue;
            }

            $values = strlen($rawValues) ? array_values(array_filter(explode('|', $rawValues), static fn (string $v): bool => $v !== '')) : [null];
            $this->addWhereIn($queryBuilder, $queryNameGenerator, $field, $values);
        }
    }

    /**
     * @param list<string|null> $values
     */
    private function addWhereIn(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $field, array $values): void
    {
        $alias = $queryBuilder->getRootAliases()[0];

        if ($values === [null]) {
            $queryBuilder->andWhere($queryBuilder->expr()->isNull(sprintf('%s.%s', $alias, $field)));

            return;
        }

        $parameterName = $queryNameGenerator->generateParameterName($field);
        $queryBuilder
            ->andWhere(sprintf('%s.%s IN (:%s)', $alias, $field, $parameterName))
            ->setParameter($parameterName, $values);
    }
}
