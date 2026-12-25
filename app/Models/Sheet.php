<?php

namespace App\Models;

use App\Models\Concerns\HoldsProblems;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Sheet extends Model
{
    use HoldsProblems;

    public const URL = '/sheet';

    protected $fillable = [
        'title',
        'description',
        'visibility',
        'owner_id',
        'share_token',
    ];

    /** Section by section, and those without one first. */
    public function problems(): BelongsToMany
    {
        return $this->belongsToMany(Problem::class, 'sheet_problem', 'sheet_id', 'problem_id')
            ->withPivot('position', 'section_id', 'note')->withTimestamps()
            ->orderBy(SheetSection::select('position')->whereColumn('sheet_sections.id', 'sheet_problem.section_id'))
            ->orderByPivot('position')->orderByPivot('id');
    }

    public function sections(): HasMany
    {
        return $this->hasMany(SheetSection::class)->orderBy('position')->orderBy('id');
    }

    /** Problems that are added without saying where go to the end, so they are in the last section. */
    protected function placeForNew(): array
    {
        return ['section_id' => $this->sections()->reorder()->orderByDesc('position')->orderByDesc('id')->value('id')];
    }

    /**
     * Puts everything in this order. Sections that are not named are deleted.
     *
     * @param  list<string>  $loose  Handles before the first section
     * @param  list<array{id: ?int, title: string, problems: list<string>}>  $sections
     * @return bool False when the sheet has other problems than these, because it was changed somewhere else
     */
    public function arrange(array $loose, array $sections): bool
    {
        return DB::transaction(function () use ($loose, $sections) {
            $ids = $this->lockProblems([...$loose, ...array_merge(...array_column($sections, 'problems'))]);
            if (! $ids) {
                return false;
            }

            $kept = [];
            $rows = array_map(fn ($handle) => [$ids[$handle], ['section_id' => null]], $loose);
            foreach ($sections as $position => $section) {
                $values = ['title' => $section['title'], 'position' => $position];
                $row = $this->sections()->find($section['id'] ?? 0);
                $row ? $row->update($values) : $row = $this->sections()->create($values);
                $kept[] = $row->id;
                array_push($rows, ...array_map(fn ($handle) => [$ids[$handle], ['section_id' => $row->id]], $section['problems']));
            }
            $this->savePlaces($rows);
            $this->sections()->whereNotIn('id', $kept)->delete();

            return true;
        });
    }

    /** A sheet of this user with the same sections, problems and notes. Later changes to one do not touch the other. */
    public function copyFor(User $user, string $title): self
    {
        return DB::transaction(function () use ($user, $title) {
            $copy = self::create([
                'title' => $title,
                'description' => $this->description,
                'visibility' => 'private',
                'owner_id' => $user->user_handle,
                'share_token' => (string) Str::uuid(),
            ]);
            $sections = $this->sections->mapWithKeys(fn (SheetSection $section) => [
                $section->id => $copy->sections()->create($section->only(['title', 'position']))->id,
            ]);
            $copy->problems()->attach($this->problems()->get()->mapWithKeys(fn (Problem $problem) => [$problem->id => [
                'position' => $problem->pivot->position,
                'section_id' => $sections[$problem->pivot->section_id] ?? null,
                'note' => $problem->pivot->note,
            ]])->all());

            return $copy;
        });
    }
}
