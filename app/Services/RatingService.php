<?php

namespace App\Services;

use App\Exceptions\RatingRefused;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductRating;
use App\Models\RatingCriterion;
use App\Models\User;
use App\Support\CriteriaTree;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Unico punto che scrive criteri e voti. Le medie si calcolano in RatingStats.
 *
 * Un voto resta legato al suo criterio: se il prodotto cambia categoria, o la
 * categoria cambia posto, i voti non si toccano. Contano di nuovo se tornano a
 * valere quei criteri.
 *
 * Ordine dei blocchi: categoria o prodotto, criteri, voti.
 */
class RatingService
{
    /** Se due operazioni si bloccano a vicenda, MySQL ne annulla una: si riprova. */
    private const ATTEMPTS = 3;

    /**
     * Salva l'elenco dei criteri di una categoria, nell'ordine dato. Quelli che
     * mancano si eliminano, ma solo se non hanno voti.
     *
     * @param  list<array{id: int|null, name: string, active: bool}>  $criteria
     * @param  array<int, int>  $known  i criteri che la pagina mostrava: se non sono quelli di adesso non si salva
     */
    public function saveCriteria(Category $category, array $criteria, array $known): void
    {
        DB::transaction(function () use ($category, $criteria, $known): void {
            $current = $this->lockCriteria($category);
            $ids = $current->modelKeys();
            $kept = array_values(array_filter(array_column($criteria, 'id')));

            if (array_diff($ids, $known) !== [] || array_diff($known, $ids) !== [] || array_diff($kept, $ids) !== []) {
                throw new RatingRefused("I criteri di {$category->name} sono stati cambiati da qualcun altro: la pagina ora è aggiornata.");
            }

            $this->delete($current->except($kept));

            foreach ($criteria as $position => $data) {
                $criterion = $data['id'] === null ? new RatingCriterion : $current->findOrFail($data['id']);
                $criterion->forceFill([
                    'category_id' => $category->id,
                    'name' => $data['name'],
                    'sort_order' => $position + 1,
                    'active' => $data['active'],
                ])->save();
            }
        }, self::ATTEMPTS);
    }

    /**
     * Prima di eliminare una categoria, dentro la stessa transazione.
     */
    public function deleteCriteriaOf(Category $category): void
    {
        $this->delete($this->lockCriteria($category));
    }

    /**
     * Salva i voti cambiati di un prodotto; un voto vuoto si toglie. Arrivano solo
     * quelli toccati nella pagina: due persone che votano criteri diversi non si
     * cancellano il lavoro. Sullo stesso criterio la seconda viene avvisata e non
     * si salva niente finché non conferma.
     *
     * @param  array<int, array{score: int|null, note: string|null, seen_score: int|null, seen_note: string|null}>  $votes  per id del criterio; `seen` è il voto che la pagina mostrava
     */
    public function saveVotes(Product $product, array $votes, User $user): void
    {
        DB::transaction(function () use ($product, $votes, $user): void {
            // È la prima lettura: chi era in fila vede già i voti di chi è passato prima.
            $current = Product::query()->lockForUpdate()->findOrFail($product->id);
            $criteria = (new CriteriaTree(lock: true))->of($current->category_id)->keyBy('id');
            $ratings = ProductRating::query()->with('user')->where('product_id', $current->id)->get()->keyBy('rating_criterion_id');
            $conflicts = [];
            $changes = [];

            foreach ($votes as $id => $vote) {
                if (! $criteria->has($id)) {
                    throw new RatingRefused("I criteri di {$current->name} sono cambiati: la pagina ora è aggiornata.");
                }

                if ($vote['score'] !== null && ($vote['score'] < ProductRating::MIN || $vote['score'] > ProductRating::MAX)) {
                    throw new InvalidArgumentException('Un voto va da 1 a 5.');
                }

                $rating = $ratings->get($id);
                $saved = [$rating?->score, $rating?->note];
                $wanted = [$vote['score'], $vote['score'] === null ? null : $vote['note']];

                if ($wanted === $saved) {
                    continue;
                }

                if ($saved !== [$vote['seen_score'], $vote['seen_note']]) {
                    $conflicts["votes.{$id}"] = $rating === null
                        ? 'Nel frattempo qualcuno ha tolto questo voto. Controlla: se salvi di nuovo vale il tuo.'
                        : "Nel frattempo {$rating->user->name} ha salvato {$rating->score}".($rating->note === null ? '' : " («{$rating->note}»)").'. Controlla: se salvi di nuovo vale il tuo.';
                }

                $changes[$id] = $wanted;
            }

            if ($conflicts !== []) {
                throw ValidationException::withMessages($conflicts);
            }

            foreach ($changes as $id => [$score, $note]) {
                $rating = $ratings->get($id) ?? (new ProductRating)->forceFill(['product_id' => $current->id, 'rating_criterion_id' => $id]);

                if ($score === null) {
                    $rating->delete();
                } else {
                    $rating->forceFill(['score' => $score, 'note' => $note, 'user_id' => $user->id])->save();
                }
            }
        }, self::ATTEMPTS);
    }

    /**
     * @return Collection<int, RatingCriterion>
     */
    private function lockCriteria(Category $category): Collection
    {
        // La categoria mette in fila due salvataggi, anche quando non ha ancora criteri.
        Category::query()->lockForUpdate()->findOrFail($category->id);

        return RatingCriterion::query()->where('category_id', $category->id)->lockForUpdate()->get();
    }

    /**
     * @param  Collection<int, RatingCriterion>  $criteria
     */
    private function delete(Collection $criteria): void
    {
        $used = $criteria->loadExists('ratings')->filter(fn (RatingCriterion $criterion) => (bool) $criterion->getAttribute('ratings_exists'));

        if ($used->isNotEmpty()) {
            throw new RatingRefused("Con dei voti già dati un criterio non si elimina, si disattiva: {$used->implode('name', ', ')}.");
        }

        RatingCriterion::query()->whereKey($criteria->modelKeys())->delete();
    }
}
