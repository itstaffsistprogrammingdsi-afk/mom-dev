<?php

namespace App\Http\Controllers;

use App\Enums\DocumentType;
use App\Enums\MeetingType;
use App\Models\MeetingTemplate;
use App\Services\TemplateContentFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class TemplateRecommendationController extends Controller
{
    public function __invoke(Request $request, TemplateContentFactory $contentFactory): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'meeting_type' => ['nullable', Rule::enum(MeetingType::class)],
            'document_type' => ['nullable', Rule::enum(DocumentType::class)],
            'division_id' => ['nullable', 'integer', 'exists:divisions,id'],
            'q' => ['nullable', 'string', 'max:100'],
            'exclude_ids' => ['nullable', 'array', 'max:50'],
            'exclude_ids.*' => ['integer'],
        ]);

        $title = mb_strtolower(trim((string) ($validated['title'] ?? '')));
        $query = mb_strtolower(trim((string) ($validated['q'] ?? '')));
        $meetingType = $validated['meeting_type'] ?? null;
        $documentType = $validated['document_type'] ?? null;
        $divisionId = isset($validated['division_id']) ? (int) $validated['division_id'] : null;
        $excludeIds = collect($validated['exclude_ids'] ?? [])->map(fn ($id) => (int) $id)->all();

        $titleTokens = $this->tokens($title);
        $queryTokens = $this->tokens($query);

        $templates = MeetingTemplate::query()
            ->where('is_active', true)
            ->whereNotIn('id', $excludeIds)
            ->with('divisions:id,name')
            ->orderBy('name')
            ->get();

        $ranked = $templates
            ->map(fn (MeetingTemplate $template) => $this->scoreTemplate(
                $template,
                $title,
                $titleTokens,
                $query,
                $queryTokens,
                $meetingType,
                $documentType,
                $divisionId,
            ))
            ->filter()
            ->sortBy([['score', 'desc'], ['name', 'asc']])
            ->take($query !== '' ? 8 : 5)
            ->map(function (array $item) use ($contentFactory) {
                /** @var MeetingTemplate $template */
                $template = $item['template'];
                $content = $template->content ?? $contentFactory->default($template->document_type);

                return [
                    'id' => $template->id,
                    'name' => $template->name,
                    'document_type' => $template->document_type?->value,
                    'meeting_type' => $template->meeting_type?->value,
                    'description' => $template->description,
                    'sections' => $template->sections ?? [],
                    'content' => $content,
                    'division_ids' => $template->divisions->pluck('id')->values()->all(),
                    'divisions' => $template->divisions
                        ->map(fn ($division) => ['id' => $division->id, 'name' => $division->name])
                        ->values()
                        ->all(),
                    'score' => round($item['score'], 1),
                    'reasons' => array_values(array_unique($item['reasons'])),
                ];
            })
            ->values();

        return response()->json([
            'templates' => $ranked,
            'meta' => [
                'query' => $query,
                'total' => $ranked->count(),
            ],
        ]);
    }

    /**
     * @param  array<int, string>  $titleTokens
     * @param  array<int, string>  $queryTokens
     * @return array{template: MeetingTemplate, score: float, reasons: array<int, string>}|null
     */
    private function scoreTemplate(
        MeetingTemplate $template,
        string $title,
        array $titleTokens,
        string $query,
        array $queryTokens,
        ?string $meetingType,
        ?string $documentType,
        ?int $divisionId,
    ): ?array {
        $score = 0.0;
        $reasons = [];

        $haystack = mb_strtolower(implode(' ', array_filter([
            $template->name,
            $template->description,
            implode(' ', $template->sections ?? []),
            implode(' ', $template->divisions->pluck('name')->all()),
        ])));

        $name = mb_strtolower($template->name);
        $manualMatched = false;

        if ($query !== '') {
            if (str_contains($haystack, $query)) {
                $score += 60;
                $reasons[] = 'search_match';
                $manualMatched = true;
            } elseif ($queryTokens !== [] && collect($queryTokens)->every(fn (string $token) => str_contains($haystack, $token))) {
                $score += 35;
                $reasons[] = 'query_match';
                $manualMatched = true;
            }

            if (! $manualMatched) {
                return null;
            }
        }

        if ($meetingType !== null && $template->meeting_type?->value === $meetingType) {
            $score += 30;
            $reasons[] = 'meeting_type_match';
        }

        if ($divisionId !== null && $template->divisions->contains('id', $divisionId)) {
            $score += 25;
            $reasons[] = 'division_match';
        }

        if ($documentType !== null && $template->document_type?->value === $documentType) {
            $score += 15;
            $reasons[] = 'document_type_match';
        }

        if (mb_strlen($name) >= 4 && mb_strlen($title) >= 4 && str_contains($title, $name)) {
            $score += 25;
            $reasons[] = 'title_template_match';
        }

        foreach ($titleTokens as $token) {
            if (! str_contains($haystack, $token)) {
                continue;
            }

            if (str_contains($name, $token)) {
                $score += 10;
                $reasons[] = 'title_template_match';
            } else {
                $score += 4;
                $reasons[] = 'title_keyword_match';
            }
        }

        if ($query === '' && $title !== '' && $score <= 0) {
            return null;
        }

        return [
            'template' => $template,
            'score' => $score,
            'reasons' => $reasons,
        ];
    }

    /**
     * @return array<int, string>
     */
    private function tokens(string $value): array
    {
        $stopwords = [
            'dan', 'yang', 'di', 'ke', 'dari', 'untuk', 'dengan', 'pada', 'dalam', 'atau',
            'the', 'and', 'of', 'for', 'a', 'an', 'to', 'in', 'on', 'at', 'by', 'with',
        ];

        /** @var Collection<int, string> $tokens */
        $tokens = collect(preg_split('/[^\pL\pN]+/u', $value) ?: [])
            ->filter(fn (string $token) => mb_strlen($token) >= 3 && ! in_array($token, $stopwords, true))
            ->unique()
            ->values();

        return $tokens->all();
    }
}
