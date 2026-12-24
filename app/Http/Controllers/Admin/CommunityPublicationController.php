<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Api\V1\CommunityController;
use App\Http\Controllers\Controller;
use App\Services\BannerImageService;
use App\Services\LegalActPdfImport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CommunityPublicationController extends Controller
{
    public function index(): View
    {
        return view('admin.community.index', ['posts' => DB::table('community_posts')->orderByDesc('id')->paginate(20)]);
    }

    public function questions(Request $request): View
    {
        $search = trim($request->string('q')->toString());
        $questions = DB::table('community_posts as post')
            ->leftJoin('users as author', 'author.id', '=', 'post.user_id')
            ->where('post.section', 'advice')
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('post.title', 'ilike', '%'.$search.'%')
                ->orWhere('post.body', 'ilike', '%'.$search.'%')
                ->orWhere('author.name', 'ilike', '%'.$search.'%')))
            ->select('post.*', 'author.name as author', 'author.public_id as author_key')
            ->selectSub(DB::table('community_responses')->whereColumn('post_id', 'post.id')->selectRaw('count(*)'), 'answer_count')
            ->selectSub(DB::table('community_reports')->whereNull('resolved_at')->whereColumn('post_id', 'post.id')->selectRaw('count(*)'), 'flags')
            ->when($request->boolean('flagged'), fn ($query) => $query->whereExists(DB::table('community_reports')->whereNull('resolved_at')->whereColumn('post_id', 'post.id')))
            ->orderByDesc('flags')->latest('post.id')->paginate(25)->withQueryString();

        return view('admin.community.questions', compact('questions', 'search'));
    }

    public function question(int $post): View
    {
        $question = DB::table('community_posts as post')
            ->leftJoin('users as author', 'author.id', '=', 'post.user_id')
            ->where('post.section', 'advice')->where('post.id', $post)
            ->first(['post.*', 'author.name as author', 'author.public_id as author_key']);
        abort_unless($question, 404);

        $answers = DB::table('community_responses as response')
            ->leftJoin('users as author', 'author.id', '=', 'response.user_id')
            ->leftJoin('lawyer_profiles as lawyer', 'lawyer.user_id', '=', 'response.user_id')
            ->where('response.post_id', $post)
            ->orderBy('response.id')
            ->select('response.*', 'author.name as author')
            ->selectRaw('case when lawyer.deleted_at is null then lawyer.id end as lawyer_id')
            ->paginate(30);

        $reports = DB::table('community_reports')->where('post_id', $post)->whereNull('resolved_at')->get()->groupBy('answer_id');

        return view('admin.community.question', compact('question', 'answers', 'reports'));
    }

    public function moderate(Request $request, int $post): RedirectResponse
    {
        $data = $request->validate(['action' => 'required|in:remove,restore,dismiss', 'answer' => 'required|integer|min:0']);
        $answer = (int) $data['answer'];
        DB::transaction(function () use ($request, $post, $answer, $data) {
            $question = DB::table('community_posts')->where('section', 'advice')->where('id', $post);
            abort_unless((clone $question)->lockForUpdate()->first(), 404);
            $target = $answer ? DB::table('community_responses')->where('post_id', $post)->where('id', $answer) : $question;
            abort_unless($target->exists(), 404);
            if ($data['action'] !== 'dismiss') {
                $target->update(['hidden_at' => $data['action'] === 'remove' ? now() : null]);
            }
            DB::table('community_reports')->where('post_id', $post)->whereNull('resolved_at')
                ->when($answer || $data['action'] !== 'remove', fn ($q) => $q->where('answer_id', $answer))
                ->update(['resolved_by' => $request->user()->id, 'resolved_at' => now()]);
            app(\App\Services\AuditService::class)->record('community.'.$data['action'], 'community_posts', $post, null,
                ['answer_id' => $answer], $request->user());
        });

        return back()->with('success', 'Moderation decision saved.');
    }

    public function importPdf(Request $request, LegalActPdfImport $importer): RedirectResponse
    {
        $data = $request->validate([
            'act' => ['required', Rule::in(['BNS', 'BNSS', 'BSA'])],
            'pdf' => ['required', 'file', 'mimes:pdf', 'max:20480'],
            'sections' => ['nullable', 'string', 'max:300', 'regex:/^\s*\d+[a-z]?(?:\s*,\s*\d+[a-z]?)*\s*$/i'],
        ]);

        try {
            $sections = $importer->extract($request->file('pdf')->getPathname());
        } catch (\RuntimeException $error) {
            return back()->withErrors(['pdf' => $error->getMessage()]);
        }

        if (! empty($data['sections'])) {
            $selected = preg_split('/\s*,\s*/', strtoupper(trim($data['sections'])));
            if (array_diff($selected, array_keys($sections)) !== []) {
                return back()->withErrors(['sections' => 'Some requested sections were not detected in the PDF.']);
            }
            $sections = array_intersect_key($sections, array_flip($selected));
        }

        if ($sections === []) {
            return back()->withErrors(['pdf' => 'No numbered provisions were detected. Upload a searchable PDF with numbered section headings.']);
        }

        $created = DB::transaction(function () use ($sections, $data, $request): int {
            $created = 0;
            foreach ($sections as $number => $body) {
                $created += DB::table('community_posts')->insertOrIgnore([
                    'demo_key' => 'legal-import-'.strtolower($data['act']).'-'.$number,
                    'user_id' => $request->user()->id,
                    'section' => 'codes',
                    'title' => "{$data['act']} Section {$number}",
                    'body' => $body,
                    'hidden_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $created;
        });

        return back()->with('success', "{$created} draft provisions imported. Review their text, then make them visible in the app. Previously imported provisions were skipped.");
    }

    public function demo(Request $request): RedirectResponse
    {
        $examples = [
            ['news', 'Demo: District court announces a help desk', 'Sample announcement. The fictional help desk explains where visitors can find filing counters and public information.'],
            ['news', 'Demo: Community legal awareness workshop', 'Sample event listing for a fictional workshop about preparing documents for a consultation.'],
            ['judgments', 'Demo judgment summary: A disputed rental deposit', 'Fictional case, provided to preview the layout. Use this space for the case name, court, citation, key issues, decision and official judgment link.'],
            ['advice', 'Demo question: What should I bring to my first lawyer meeting?', 'Example only. I have an agreement and several emails. How should I organize these for my appointment?'],
            ['advice', 'Demo question: How should I organize records about a rental deposit?', 'Example only. I have receipts and messages and would like to prepare for a discussion with an advocate.'],
        ];

        foreach ($examples as $index => [$section, $title, $body]) {
            DB::table('community_posts')->insertOrIgnore([
                'demo_key' => 'community-preview-'.($index + 1),
                'user_id' => $request->user()->id,
                'section' => $section,
                'category' => $index === 1 ? 'legal-awareness' : 'general',
                'title' => $title,
                'body' => $body,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return back()->with('success', 'Demo posts are available in the app.');
    }

    public function update(Request $request, int $post, BannerImageService $images): RedirectResponse
    {
        $entry = DB::table('community_posts')->find($post);
        abort_unless($entry, 404);

        $data = $request->validate([
            ...($entry->section === 'news' ? $this->newsRules() : []),
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:20000'],
        ]);
        $data = $this->prepareArticle($request, $data, $images, $entry->news_content);
        abort_unless(DB::table('community_posts')->where('id', $post)->update([...$data, 'updated_at' => now()]), 404);

        return back()->with('success', 'Post updated.');
    }

    public function visibility(Request $request, int $post): RedirectResponse
    {
        $data = $request->validate(['visible' => ['required', 'boolean']]);
        abort_unless(DB::table('community_posts')->where('id', $post)->update([
            'hidden_at' => $data['visible'] ? null : now(),
            'updated_at' => now(),
        ]), 404);

        return back()->with('success', 'Visibility updated.');
    }

    public function store(Request $request, BannerImageService $images): RedirectResponse
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:200'], 'body' => ['required', 'string', 'max:20000'], 'section' => ['required', Rule::in(CommunityController::SECTIONS)], ...($request->input('section') === 'news' ? $this->newsRules() : [])]);
        $data = $this->prepareArticle($request, $data, $images);
        DB::table('community_posts')->insert([...$data, 'user_id' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('success', 'Article published.');
    }

    private function prepareArticle(Request $request, array $data, BannerImageService $images, ?string $previous = null): array
    {
        if (isset($data['news_content'])) {
            $parts = json_decode($data['news_content'], true);
            $existing = array_column(json_decode($previous ?? '[]', true), 'image');
            $uploads = $data['article_images'] ?? [];
            $content = [];
            $imageCount = 0;
            if (! is_array($parts) || ! array_is_list($parts) || count($parts) > 2000) {
                throw ValidationException::withMessages(['body' => 'Simplify the article formatting and try again.']);
            }
            foreach ($parts as $part) {
                if (is_string($part['text'] ?? null)) {
                    $content[] = ['text' => $part['text'], 'bold' => ! empty($part['bold']), 'italic' => ! empty($part['italic']), 'underline' => ! empty($part['underline'])];
                } elseif (is_string($part['image'] ?? null) && in_array($part['image'], $existing, true)) {
                    $content[] = ['image' => $part['image']];
                    $imageCount++;
                } elseif (is_int($part['upload'] ?? null) && isset($uploads[$part['upload']])) {
                    $content[] = ['upload' => $part['upload']];
                    $imageCount++;
                } else {
                    throw ValidationException::withMessages(['body' => 'Reinsert the missing article image.']);
                }
            }
            $body = trim(implode('', array_column($content, 'text')));
            if ($body === '' || mb_strlen($body) > 20000 || $imageCount > 10) {
                throw ValidationException::withMessages(['body' => 'Enter 1–20,000 characters and up to 10 article images.']);
            }
            foreach ($content as $index => $part) {
                if (isset($part['upload'])) {
                    $content[$index] = ['image' => $images->store($uploads[$part['upload']], $request->user())];
                }
            }
            $data['body'] = $body;
            $data['news_content'] = json_encode($content, JSON_THROW_ON_ERROR);
        }
        if (isset($data['cover_image'])) {
            $data['cover_url'] = $images->store($data['cover_image'], $request->user());
        }
        unset($data['cover_image'], $data['article_images']);

        return $data;
    }

    /** @return array<string, array<int, mixed>> */
    private function newsRules(): array
    {
        return [
            'category' => ['sometimes', 'required', Rule::in(array_keys(CommunityController::NEWS_CATEGORIES))],
            'cover_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'cover_url' => ['nullable', 'url:http,https', 'max:2048'],
            'news_content' => ['sometimes', 'required', 'json', 'max:250000'],
            'article_images' => ['sometimes', 'array', 'max:10'],
            'article_images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }
}
