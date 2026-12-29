<?php

namespace App\Support;

use App\Models\RatingCriterion;
use Illuminate\Database\Eloquent\Collection;

/**
 * Quali criteri di rating valgono per ogni categoria.
 *
 * Si parte dalla categoria del prodotto e si sale: valgono i criteri della prima
 * che ne ha almeno uno attivo, e solo quelli. Gli elenchi di due livelli non si
 * sommano mai. Una categoria con tutti i criteri disattivati torna quindi a usare
 * quelli della categoria che la contiene.
 *
 * Due prodotti si confrontano se i loro criteri vengono dalla stessa categoria.
 */
class CriteriaTree
{
    public readonly CategoryTree $categories;

    /** @var array<int, Collection<int, RatingCriterion>> i criteri attivi per id della loro categoria */
    private array $active;

    /** @param  bool  $lock  dentro la transazione che scrive i voti: aspetta chi sta cambiando i criteri */
    public function __construct(bool $lock = false)
    {
        $this->categories = new CategoryTree;
        $this->active = RatingCriterion::query()
            ->when($lock, fn ($query) => $query->sharedLock())
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->where('active', true)
            ->groupBy('category_id')
            ->all();
    }

    /**
     * La categoria da cui vengono i criteri: lei stessa, una che la contiene o nessuna.
     */
    public function ownerOf(int $categoryId): ?int
    {
        return array_find($this->categories->withAncestors($categoryId), fn (int $id) => isset($this->active[$id]));
    }

    /**
     * I criteri che valgono per una categoria, in ordine.
     *
     * @return Collection<int, RatingCriterion>
     */
    public function of(int $categoryId): Collection
    {
        return $this->active[$this->ownerOf($categoryId) ?? 0] ?? new Collection;
    }

    /**
     * Le categorie che usano gli stessi criteri.
     *
     * @return array<int, list<int>> per id della categoria da cui vengono i criteri
     */
    public function groups(): array
    {
        $groups = [];

        foreach ($this->categories->ids() as $id) {
            $owner = $this->ownerOf($id);

            if ($owner !== null) {
                $groups[$owner][] = $id;
            }
        }

        return $groups;
    }
}
