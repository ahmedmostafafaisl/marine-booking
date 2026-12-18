<?php

namespace App\Services;

use App\Models\FeatureDefinition;
use App\Repositories\Contracts\FeatureDefinitionRepositoryInterface;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FeatureDefinitionService
{
    public function __construct(protected FeatureDefinitionRepositoryInterface $repository) {}

    public function create(array $data): FeatureDefinition
    {
        $this->assertKeyIsUnique($data['key'], $data['category_id']);

        $this->applyOptions($data, true);

        return $this->repository->create($data);
    }

    public function update(FeatureDefinition $definition, array $data): FeatureDefinition
    {
        $targetCategoryId = $data['category_id'] ?? $definition->category_id;

        if ($data['key'] !== $definition->key || $targetCategoryId !== $definition->category_id) {
            $this->assertKeyIsUnique($data['key'], $targetCategoryId, $definition->id);
        }

        $this->applyOptions($data, false);

        return $this->repository->update($definition, $data);
    }

    public function delete(FeatureDefinition $definition): void
    {
        // Soft delete only — existing activity_feature_values referencing this
        // definition remain intact and readable; only new activities lose the
        // ability to set this feature (forCategory() filters status='active',
        // and soft-deleted rows never match a status filter meaningfully anyway).
        $this->repository->delete($definition);
    }

    protected function assertKeyIsUnique(string $key, int $categoryId, ?int $ignoreId = null): void
    {
        if ($this->repository->keyExists($key, $categoryId, $ignoreId)) {
            throw ValidationException::withMessages([
                'key' => ["The key '{$key}' is already used in this category."],
            ]);
        }
    }

    /**
     * Turns the two textareas ("key|Label" lines, English and Arabic) into `options` and `options_ar`.
     * The English list defines the keys; an Arabic line is matched to it by key. With only an Arabic list,
     * the keys come from it and the English labels stay empty (the display falls back to the Arabic one).
     */
    protected function applyOptions(array &$data, bool $creating): void
    {
        $hasEn = array_key_exists('options_raw', $data);
        $hasAr = array_key_exists('options_ar_raw', $data);
        $en = $hasEn && filled($data['options_raw']) ? $this->parseOptions($data['options_raw']) : null;
        $ar = $hasAr && filled($data['options_ar_raw']) ? $this->parseOptions($data['options_ar_raw']) : null;

        if ($en === null && $ar !== null) {
            $en = array_map(fn ($o) => ['key' => $o['key'], 'label' => ''], $ar);
        }

        if ($hasEn || $hasAr) {
            if (! ($creating && $en === null)) {
                $data['options'] = $en;
            }
            $data['options_ar'] = $ar;
        }
        unset($data['options_raw'], $data['options_ar_raw']);
    }

    /**
     * Parses an admin-submitted textarea of "key|Label" lines into the
     * structured options array stored on the definition.
     */
    protected function parseOptions(string $raw): array
    {
        $options = [];

        foreach (preg_split('/\r\n|\r|\n/', trim($raw)) as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            [$key, $label] = array_pad(explode('|', $line, 2), 2, null);
            $options[] = [
                'key' => Str::slug(trim($key), '_'),
                'label' => trim($label ?? $key),
            ];
        }

        return $options;
    }
}
