<?php

namespace App\Services;

use App\Models\Category;
use App\Repositories\Contracts\CategoryRepositoryInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CategoryService
{
    public function __construct(protected CategoryRepositoryInterface $repository) {}

    public function create(array $data, ?UploadedFile $image = null): Category
    {
        return DB::transaction(function () use ($data, $image) {
            $data['slug'] = $this->generateUniqueSlug(Category::slugFrom($data['name'] ?? null, $data['name_ar'] ?? null, 'category'));

            if ($image) {
                $data['image'] = $image->store('categories', 'public');
            }

            return $this->repository->create($data);
        });
    }

    public function update(Category $category, array $data, ?UploadedFile $image = null): Category
    {
        return DB::transaction(function () use ($category, $data, $image) {
            if (filled($data['name'] ?? null) && $data['name'] !== $category->name) {
                $data['slug'] = $this->generateUniqueSlug(Category::slugFrom($data['name'], $data['name_ar'] ?? $category->name_ar, 'category'), $category->id);
            }

            if ($image) {
                if ($category->image) {
                    Storage::disk('public')->delete($category->image);
                }

                $data['image'] = $image->store('categories', 'public');
            }

            return $this->repository->update($category, $data);
        });
    }

    public function delete(Category $category): void
    {
        if ($category->image) {
            Storage::disk('public')->delete($category->image);
        }

        $this->repository->delete($category);
    }

    /** @param  string  $base  a slug already (Category::slugFrom), made unique here */
    protected function generateUniqueSlug(string $base, ?int $ignoreId = null): string
    {
        $slug = $base;
        $suffix = 1;

        while ($this->repository->slugExists($slug, $ignoreId)) {
            $slug = $base . '-' . $suffix;
            $suffix++;
        }

        return $slug;
    }
}
