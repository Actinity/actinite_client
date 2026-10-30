<?php

namespace Actinity\ActiniteClient;

use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class NodeQuery
{
    private static int $nextAlias = 0;

    private Builder $query;

    private string $alias;

    private ?string $edgeAlias = null;

    private array $orders = [];

    private array $preloads = [];

    public function __construct(private readonly ActiniteClient $client)
    {
        $this->alias = 'ac_node_'.self::$nextAlias++;
        $publication = $this->alias.'_publication';
        $this->query = DB::table('ac_published_nodes as '.$this->alias)
            ->join('ac_published_locales as '.$publication, $publication.'.node_id', '=', $this->alias.'.id')
            ->where($publication.'.locale', $client->locale)
            ->select($this->alias.'.*');
    }

    public function __clone(): void
    {
        $this->query = clone $this->query;
    }

    /** @internal */
    public static function forRelation(ActiniteClient $client, string $id, string $name, bool $incoming = false): self
    {
        Slug::validate($name);
        $result = new self($client);
        $edge = $result->alias.'_edge';
        $anchor = new self($client);
        $anchor->whereId($id);

        $result->query->whereExists($anchor->query->selectRaw('1'))
            ->join('ac_published_relations as '.$edge, function ($join) use ($result, $edge, $id, $name, $incoming) {
                $join->on($edge.($incoming ? '.r_from' : '.r_to'), '=', $result->alias.'.id')
                    ->where($edge.($incoming ? '.r_to' : '.r_from'), ActiniteClient::strtoid($id))
                    ->where($edge.'.r_name', $name);
            });

        if (! $incoming) {
            $result->edgeAlias = $edge;
        }

        return $result;
    }

    public function whereDefinition(string ...$definitions): self
    {
        if ($definitions === []) {
            throw new InvalidArgumentException('Supply at least one definition.');
        }

        $this->query->whereIn($this->alias.'._definition', array_map(Slug::validate(...), $definitions));

        return $this;
    }

    public function whereId(string $id): self
    {
        return $this->whereIds([$id]);
    }

    public function whereIds(array $ids): self
    {
        $this->query->whereIn($this->alias.'.id', array_map(ActiniteClient::strtoid(...), $ids));

        return $this;
    }

    public function whereRef(string $ref): self
    {
        $this->query->where($this->alias.'._ref', $ref);

        return $this;
    }

    public function where(string $field, mixed $operator, mixed $value = null): self
    {
        if (func_num_args() === 2) {
            $value = $operator;
            $operator = '=';
        }

        if (! is_string($operator) || ! in_array(strtolower($operator), ['=', '!=', '<>', '<', '<=', '>', '>=', 'like', 'not like'], true)) {
            throw new InvalidArgumentException('Unsupported content comparison operator.');
        }

        $this->query->whereExists($this->contentQuery($field)->where('content', strtolower($operator), $this->text($value)));

        return $this;
    }

    public function whereIn(string $field, array $values): self
    {
        $this->query->whereExists($this->contentQuery($field)->whereIn('content', array_map($this->text(...), $values)));

        return $this;
    }

    public function whereHas(string $path, ?Closure $constraint = null): self
    {
        return $this->relationshipPredicate($path, $constraint, false);
    }

    public function whereDoesntHave(string $path, ?Closure $constraint = null): self
    {
        return $this->relationshipPredicate($path, $constraint, true);
    }

    public function orderBy(string $field, string $direction = 'asc'): self
    {
        Slug::field($field);
        $direction = strtolower($direction);
        if (! in_array($direction, ['asc', 'desc'], true)) {
            throw new InvalidArgumentException('Sort direction must be asc or desc.');
        }
        $this->orders[] = [$field, $direction];

        return $this;
    }

    public function limit(int $limit): self
    {
        if ($limit < 0) {
            throw new InvalidArgumentException('Limit cannot be negative.');
        }
        $this->query->limit($limit);

        return $this;
    }

    public function offset(int $offset): self
    {
        if ($offset < 0) {
            throw new InvalidArgumentException('Offset cannot be negative.');
        }
        $this->query->offset($offset);

        return $this;
    }

    public function with(string ...$paths): self
    {
        foreach ($paths as $path) {
            Slug::path($path);
            $this->preloads[] = $path;
        }

        return $this;
    }

    /** @return Collection<int, Node> */
    public function get(): Collection
    {
        $nodes = $this->client->hydrate($this->orderedQuery()->get());
        $this->client->preload($nodes, $this->preloads);

        return $nodes;
    }

    public function first(): ?Node
    {
        $query = clone $this;
        // An explicit zero limit must still produce no result.
        if ($query->query->limit !== 0) {
            $query->limit(1);
        }

        return $query->get()->first();
    }

    public function count(): int
    {
        // Count the selected window too, without hydrating its nodes.
        return DB::query()->fromSub(clone $this->query, 'ac_matches')->count();
    }

    public function exists(): bool
    {
        return (clone $this->query)->exists();
    }

    private function contentQuery(string $field): Builder
    {
        return DB::table('ac_published_content')
            ->select('content')
            ->whereColumn('node_id', $this->alias.'.id')
            ->where('locale', $this->client->locale)
            ->where('field', Slug::field($field));
    }

    private function relationshipPredicate(string $path, ?Closure $constraint, bool $not): self
    {
        $segments = Slug::path($path);
        $name = array_shift($segments);
        $related = new self($this->client);
        $edge = $related->alias.'_edge';
        $related->query->join('ac_published_relations as '.$edge, function ($join) use ($edge, $related, $name) {
            $join->on($edge.'.r_to', '=', $related->alias.'.id')
                ->whereColumn($edge.'.r_from', $this->alias.'.id')
                ->where($edge.'.r_name', $name);
        });

        if ($segments !== []) {
            $related->whereHas(implode('.', $segments), $constraint);
        } elseif ($constraint !== null) {
            $constraint($related);
        }

        $this->query->whereExists($related->query->selectRaw('1'), 'and', $not);

        return $this;
    }

    private function orderedQuery(): Builder
    {
        $query = clone $this->query;
        foreach ($this->orders as [$field, $direction]) {
            $content = $this->contentQuery($field)->limit(1);
            // Keep missing fields last on every database and in both directions.
            $query->orderByRaw('case when ('.$content->toSql().') is null then 1 else 0 end', $content->getBindings())
                ->orderBy($content, $direction);
        }

        if ($this->orders === [] && $this->edgeAlias !== null) {
            $query->orderBy($this->edgeAlias.'.r_order');
        }

        return $query->orderBy($this->alias.'.id');
    }

    private function text(mixed $value): string
    {
        if (! is_scalar($value)) {
            throw new InvalidArgumentException('Content comparisons require a scalar value.');
        }

        return (string) $value;
    }
}
