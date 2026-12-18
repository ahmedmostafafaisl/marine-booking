<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\ActivityBookingOption;
use App\Repositories\Contracts\ActivityBookingOptionRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ActivityBookingOptionService
{
    public function __construct(protected ActivityBookingOptionRepositoryInterface $repository) {}

    public function create(Activity $activity, array $data): ActivityBookingOption
    {
        return DB::transaction(function () use ($activity, $data) {
            $data['activity_id'] = $activity->id;
            $data['slug'] = $this->generateUniqueSlug($activity->id, ActivityBookingOption::slugFrom($data['name'] ?? null, $data['name_ar'] ?? null, 'option'));

            if (! empty($data['is_default'])) {
                $this->repository->demoteExistingDefaults($activity->id);
            }

            return $this->repository->create($data);
        });
    }

    public function update(ActivityBookingOption $option, array $data): ActivityBookingOption
    {
        return DB::transaction(function () use ($option, $data) {
            if (filled($data['name'] ?? null) && $data['name'] !== $option->name) {
                $data['slug'] = $this->generateUniqueSlug($option->activity_id, ActivityBookingOption::slugFrom($data['name'], null, 'option'), $option->id);
            }

            if (! empty($data['is_default'])) {
                $this->repository->demoteExistingDefaults($option->activity_id, $option->id);
            }

            return $this->repository->update($option, $data);
        });
    }

    public function delete(ActivityBookingOption $option): void
    {
        $this->repository->delete($option);
    }

    /** @param  string  $base  a slug already (ActivityBookingOption::slugFrom), made unique here */
    protected function generateUniqueSlug(int $activityId, string $base, ?int $ignoreId = null): string
    {
        $slug = $base;
        $suffix = 1;

        while ($this->repository->slugExistsForActivity($activityId, $slug, $ignoreId)) {
            $slug = $base . '-' . $suffix;
            $suffix++;
        }

        return $slug;
    }
}
