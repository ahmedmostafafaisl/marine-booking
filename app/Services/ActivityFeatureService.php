<?php

namespace App\Services;

use App\Models\Activity;
use App\Repositories\Contracts\ActivityFeatureValueRepositoryInterface;
use App\Repositories\Contracts\FeatureDefinitionRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ActivityFeatureService
{
    public function __construct(
        protected FeatureDefinitionRepositoryInterface $definitionRepository,
        protected ActivityFeatureValueRepositoryInterface $valueRepository,
    ) {}

    /**
     * Builds validation rules dynamically from a category's active feature
     * definitions — one query, not one per field. Accepts a raw category
     * id (not an Activity) so it can be used both for an existing
     * activity's feature sync AND for the combined create-activity
     * endpoint, where no Activity row exists yet at validation time.
     */
    public function buildValidationRulesForCategory(int $categoryId): array
    {
        $definitions = $this->definitionRepository->forCategory($categoryId);

        $rules = [];

        foreach ($definitions as $definition) {
            $base = $definition->is_required ? 'required' : 'nullable';
            $field = "features.{$definition->key}";

            // A required text is satisfied by either language (`features.key` or `features_ar.key`).
            $textBase = $definition->is_required ? 'required_without:features_ar.'.$definition->key : 'nullable';

            $rules[$field] = match ($definition->type) {
                'text' => [$textBase, 'nullable', 'string', 'max:1000'],
                'number' => [$base, 'numeric'],
                'boolean' => [$base, 'boolean'],
                'select' => [$base, Rule::in(collect($definition->options)->pluck('key'))],
                'multi_select' => [$base, 'array'],
            };

            if ($definition->type === 'text') {
                $rules["features_ar.{$definition->key}"] = [$definition->is_required ? 'required_without:'.$field : 'nullable', 'nullable', 'string', 'max:1000'];
            }

            if ($definition->type === 'multi_select') {
                $rules["{$field}.*"] = [Rule::in(collect($definition->options)->pluck('key'))];
            }
        }

        return $rules;
    }

    /**
     * @deprecated kept for the standalone SyncActivityFeaturesRequest;
     * new call sites should use buildValidationRulesForCategory() directly.
     */
    public function buildValidationRules(Activity $activity): array
    {
        return $this->buildValidationRulesForCategory($activity->category_id);
    }

    /**
     * Persists submitted feature values. Re-validates that every submitted
     * key actually belongs to the activity's category — defense in depth,
     * since a key with no corresponding active definition would otherwise
     * pass through the FormRequest's dynamically-built rules completely
     * unvalidated (Laravel only validates keys it has rules for).
     */
    public function sync(Activity $activity, array $values, array $valuesAr = []): void
    {
        $definitions = $this->definitionRepository->forCategory($activity->category_id)->keyBy('key');

        // Only a text feature has an Arabic value; every key sent (either way) must belong to the category.
        foreach (array_keys($valuesAr) as $key) {
            if (! $definitions->get($key)) {
                throw ValidationException::withMessages([
                    "features_ar.{$key}" => ["'{$key}' is not a valid feature for this activity's category."],
                ]);
            }
        }

        $valuesAr = array_filter($valuesAr, fn ($v, $k) => $definitions->get($k)?->type === 'text', ARRAY_FILTER_USE_BOTH);

        // A text sent in Arabic only still needs its row.
        foreach (array_keys($valuesAr) as $key) {
            if (! array_key_exists($key, $values)) {
                $values[$key] = null;
            }
        }

        DB::transaction(function () use ($activity, $values, $valuesAr, $definitions) {
            foreach ($values as $key => $value) {
                $definition = $definitions->get($key);

                if (! $definition) {
                    throw ValidationException::withMessages([
                        "features.{$key}" => ["'{$key}' is not a valid feature for this activity's category."],
                    ]);
                }

                $columns = match ($definition->type) {
                    'text', 'select' => ['value_text' => $value, 'value_number' => null, 'value_boolean' => null, 'value_json' => null],
                    'number' => ['value_text' => null, 'value_number' => $value, 'value_boolean' => null, 'value_json' => null],
                    'boolean' => ['value_text' => null, 'value_number' => null, 'value_boolean' => (bool) $value, 'value_json' => null],
                    'multi_select' => ['value_text' => null, 'value_number' => null, 'value_boolean' => null, 'value_json' => $value],
                };

                // Arabic is only touched when it was sent, so a client that only knows English never wipes it.
                if (array_key_exists($key, $valuesAr)) {
                    $columns['value_text_ar'] = $valuesAr[$key];
                }

                $this->valueRepository->upsert($activity->id, $definition->id, $columns);
            }
        });
    }
}
