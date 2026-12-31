<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\NotificationService;
use App\Support\ApiResponse;
use App\Support\LegalSectionSearch;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CommunityController extends Controller
{
    public const SECTIONS = ['news', 'codes', 'judgments', 'learning'];

    public const ADVICE_CATEGORIES = ['Civil', 'Bail', 'Family Matter', 'Criminal', 'Property', 'Consumer', 'Employment', 'Taxation', 'Other'];

    public const NEWS_CATEGORIES = [
        'general' => 'General',
        'legislation' => 'Legislation',
        'court-rulings' => 'Court rulings',
        'policy' => 'Policy',
        'legal-awareness' => 'Legal awareness',
    ];

    public function report(Request $request, int $post): JsonResponse
    {
        $data = $request->validate([
            'answer_id' => ['nullable', 'integer', 'min:1'],
            'reason' => ['required', 'in:Spam,Abusive language,Misleading,Other'],
        ]);
        $answer = (int) ($data['answer_id'] ?? 0);
        DB::transaction(function () use ($request, $post, $answer, $data) {
            abort_unless(DB::table('community_posts')->where('section', 'advice')
                ->whereNull('hidden_at')->lockForUpdate()->find($post), 404);
            if ($answer) {
                abort_unless(DB::table('community_responses')->where('post_id', $post)
                    ->whereNull('hidden_at')->find($answer), 404);
            }
            DB::table('community_reports')->updateOrInsert([
                'post_id' => $post, 'answer_id' => $answer, 'reporter_id' => $request->user()->id,
            ], ['reason' => $data['reason'], 'created_at' => now(), 'resolved_at' => null, 'resolved_by' => null]);
        });

        return ApiResponse::success([], 'Report received.');
    }

    public function counts(Request $request): JsonResponse
    {
        $visible = DB::table('community_posts as p')->whereNull('p.hidden_at');
        $unanswered = (clone $visible)->where('p.section', 'advice')
            ->whereNotExists(fn ($answers) => $answers->selectRaw('1')
                ->from('community_responses as r')->whereNull('r.hidden_at')->join('users as u', 'u.id', '=', 'r.user_id')
                ->whereColumn('r.post_id', 'p.id')->where('u.account_type', 'lawyer'))->count();
        $unread = $visible->whereIn('p.section', ['news', 'learning'])
            ->whereNotExists(fn ($reads) => $reads->selectRaw('1')->from('community_post_reads as r')
                ->whereColumn('r.post_id', 'p.id')->where('r.user_id', $request->user()->id))
            ->selectRaw('p.section, count(*) as total')->groupBy('p.section')->pluck('total', 'section');

        return ApiResponse::success([
            'advice' => $unanswered,
            'news' => (int) ($unread['news'] ?? 0),
            'learning' => (int) ($unread['learning'] ?? 0),
        ]);
    }

    public function viewPost(Request $request, int $post): JsonResponse
    {
        DB::table('community_posts')->where('id', $post)->whereNull('hidden_at')->increment('views');
        if ($request->user()->account_type === 'lawyer') {
            DB::table('community_post_reads')->insertOrIgnoreUsing(
                ['user_id', 'post_id'],
                DB::table('community_posts')->selectRaw('? as user_id, id', [$request->user()->id])
                    ->where('id', $post)->whereNull('hidden_at')->whereIn('section', ['news', 'learning']),
            );
        }

        return ApiResponse::success([]);
    }

    public function bookmark(Request $request, int $post): JsonResponse
    {
        abort_unless(DB::table('community_posts')->where('id', $post)->where('section', 'news')->whereNull('hidden_at')->exists(), 404);
        $request->validate(['saved' => 'required|boolean']);
        $key = ['post_id' => $post, 'user_id' => $request->user()->id];
        if ($request->boolean('saved')) {
            DB::table('news_bookmarks')->insertOrIgnore($key);
        } else {
            DB::table('news_bookmarks')->where($key)->delete();
        }

        return ApiResponse::success(['saved' => $request->boolean('saved')]);
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['section' => ['required', Rule::in([...self::SECTIONS, 'advice'])], 'q' => ['nullable', 'string', 'max:200'], 'status' => ['nullable', Rule::in(['Answered', 'Unanswered'])], 'category' => ['nullable', Rule::in($request->input('section') === 'advice' ? self::ADVICE_CATEGORIES : array_keys(self::NEWS_CATEGORIES))], 'sort' => ['nullable', Rule::in(['newest', 'oldest', 'replies'])]]);
        $mine = $data['section'] === 'advice' && $request->boolean('mine');
        $userId = $request->user()->id;
        $answers = DB::table('community_responses as answer')->whereNull('answer.hidden_at')
            ->join('users as advocate', 'advocate.id', '=', 'answer.user_id')
            ->whereColumn('answer.post_id', 'p.id')
            ->when($data['section'] === 'advice', fn ($query) => $query->where('advocate.account_type', 'lawyer'));
        $saved = DB::table('news_bookmarks as b')->whereColumn('b.post_id', 'p.id')->where('b.user_id', $userId);
        $posts = DB::table('community_posts as p')->join('users as u', 'u.id', '=', 'p.user_id')
            ->when($request->boolean('saved'), fn ($query) => $query->whereExists(clone $saved))
            ->where('p.section', $data['section'])
            ->when($mine, fn ($query) => $query->where('p.user_id', $userId), fn ($query) => $query->whereNull('p.hidden_at'))
            ->when(! empty($data['q']), function ($query) use ($data): void {
                if ($data['section'] === 'codes') {
                    LegalSectionSearch::apply($query, $data['q'], 'p.title', 'p.body');
                } else {
                    $query->whereAny(['p.title', 'p.body'], 'ilike', '%'.$data['q'].'%');
                }
            })
            ->when(in_array($data['section'], ['news', 'advice'], true) && isset($data['category']), fn ($query) => $query->where('p.category', $data['category']))
            ->when(! empty($data['status']), function ($query) use ($data, $answers): void {
                $query->whereExists((clone $answers)->select('answer.id'), 'and', $data['status'] === 'Unanswered');
            })
            ->when($data['section'] === 'advice' && ($data['sort'] ?? '') === 'replies', fn ($query) => $query->orderByDesc('response_count'))
            ->when(
                $data['section'] === 'codes' || ($data['section'] === 'advice' && ($data['sort'] ?? '') === 'oldest'),
                fn ($query) => $query->orderBy('p.id'),
                fn ($query) => $query->orderByDesc('p.id'),
            )->select('p.id', 'p.title', 'p.body', 'p.created_at', 'p.demo_key', 'p.category', 'p.cover_url')
            ->selectRaw($data['section'] === 'advice'
                ? "coalesce(nullif(trim(p.public_name), ''), 'Anonymous') as author"
                : 'u.name as author')
            ->selectSub((clone $answers)->selectRaw('count(*)'), 'response_count')
            ->when($data['section'] === 'advice' && $request->user()->hasRole('lawyer'), fn ($query) => $query
                ->selectSub((clone $answers)->where('answer.user_id', $userId)
                    ->select('answer.body')->latest('answer.id')->limit(1), 'my_answer'))
            ->addSelect('p.views', 'p.news_content')
            ->when($mine, fn ($query) => $query->addSelect('p.hidden_at'))
            ->selectSub((clone $saved)->selectRaw('count(*)'), 'saved')
            ->selectSub((clone $answers)->leftJoin('attachments as avatar', 'avatar.id', '=', 'advocate.avatar_attachment_id')
                ->selectRaw('case when avatar.is_private = false then avatar.disk_path end')->latest('answer.id')->limit(1), 'answer_avatar')
            ->selectSub((clone $answers)->select('advocate.name')->latest('answer.id')->limit(1), 'answer_author')
            ->when($data['section'] === 'advice', fn ($query) => $query->addSelect('p.public_name', 'p.public_state')
                ->selectSub((clone $answers)->select('answer.body')->latest('answer.id')->limit(1), 'answer_body'))
            ->simplePaginate(20);

        $result = $posts->toArray();
        foreach ($result['data'] as $post) {
            if ($data['section'] === 'codes') {
                $post->body = LegalSectionSearch::displayBody($post->body);
            }
            if (str_starts_with($post->demo_key ?? '', 'community-preview-')) {
                $post->title = preg_replace('/^Demo(?: question| judgment summary)?:\s*/i', '', $post->title);
                if ($data['section'] !== 'advice') {
                    $post->title = 'Illustration · '.$post->title;
                }
            }
        }
        if ($data['section'] === 'news') {
            foreach ($result['data'] as $story) {
                $story->news_content = json_decode($story->news_content ?? '[]', true);
                if (! $story->cover_url) {
                    $story->cover_url = collect($story->news_content)->firstWhere('image', '!=', null)['image'] ?? null;
                }
            }
            $result['categories'] = DB::table('community_posts')->where('section', 'news')->whereNull('hidden_at')->distinct()->pluck('category');
        }

        return ApiResponse::success($result);
    }

    public function question(Request $request): JsonResponse
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:200'], 'body' => ['required', 'string', 'max:5000'], 'category' => ['nullable', Rule::in(self::ADVICE_CATEGORIES)], 'public_name' => ['nullable', 'string', 'max:40'], 'public_state' => ['nullable', 'string', 'max:50']]);
        $id = DB::table('community_posts')->insertGetId([...$data, 'category' => $data['category'] ?? 'Other', 'section' => 'advice', 'user_id' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);

        return ApiResponse::success(['id' => $id], status: 201);
    }

    public function responses(Request $request, int $post): JsonResponse
    {
        $entry = DB::table('community_posts')->where('id', $post)->first(['hidden_at', 'section', 'user_id']);
        abort_unless($entry && ($entry->hidden_at === null || (
            $entry->section === 'advice' && (int) $entry->user_id === (int) $request->user()->id
        )), 404);
        $items = DB::table('community_responses as r')->whereNull('r.hidden_at')->join('users as u', 'u.id', '=', 'r.user_id')
            ->leftJoin('lawyer_profiles as lawyer', 'lawyer.user_id', '=', 'u.id')
            ->leftJoin('attachments as avatar', function ($join): void {
                $join->on('avatar.id', '=', 'u.avatar_attachment_id')->where('avatar.is_private', false);
            })
            ->leftJoin('community_responses as parent', 'parent.id', '=', 'r.parent_id')
            ->leftJoin('users as writer', 'writer.id', '=', 'parent.user_id')
            ->where('r.post_id', $post)->orderByDesc('r.id')
            ->select('r.id', 'r.body', 'r.parent_id', 'u.name as author', 'u.account_type as role', 'writer.name as reply_to', 'parent.body as parent_body', 'lawyer.id as lawyer_profile_id', 'avatar.disk_path as avatar_path', 'r.created_at')
            ->simplePaginate(40);

        return ApiResponse::success($items);
    }

    private function publishedCodes(): Builder
    {
        return DB::table('community_posts')->where('section', 'codes')->whereNull('hidden_at')
            ->where(fn ($q) => $q->whereNull('demo_key')->orWhere('demo_key', 'not like', 'community-preview-%'))
            ->whereRaw("title ~ '^BNSS? Section [1-9][0-9]{0,3}[A-Z]?$'");
    }

    public function codeIndex(): JsonResponse
    {
        return ApiResponse::success($this->publishedCodes()->distinct()->orderBy('title')->pluck('title'));
    }

    public function codeSection(string $act, string $number): JsonResponse
    {
        $title = strtoupper($act).' Section '.strtoupper($number);
        $body = $this->publishedCodes()->where('title', $title)->latest('id')->value('body');
        abort_if($body === null, 404);

        return ApiResponse::success(['title' => $title, 'body' => LegalSectionSearch::displayBody($body)]);
    }

    public function publicCodes(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'max:150'],
            'act' => ['nullable', Rule::in(['BNS', 'BNSS'])],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
        ]);
        $query = $this->publishedCodes()
            ->when($data['act'] ?? null, fn ($q, $act) => $q->where('title', 'like', $act.' Section %'));
        LegalSectionSearch::apply($query, trim($data['q']), 'title', 'body');
        $rows = $query->orderBy('title')->orderBy('id')->simplePaginate(10, ['title', 'body']);

        return ApiResponse::success([
            'sections' => $rows->getCollection()->map(fn ($row) => [
                'title' => $row->title, 'body' => LegalSectionSearch::displayBody($row->body),
            ]),
            'more' => $rows->hasMorePages(),
        ]);
    }

    public function questionGuide(): JsonResponse
    {
        return ApiResponse::success([
            'email_enabled' => NotificationService::answerEmailEnabled(),
            'sample_lawyers' => DB::table('sample_lawyers')->orderBy('id')->limit(10)->get(['name', 'practice', 'city']),
        ]);
    }

    public function publishAnswer(Request $request, int $post): JsonResponse
    {
        $lawyer = $request->user()->lawyerProfile;
        abort_unless($lawyer && $lawyer->is_active && $lawyer->verification_status === 'approved'
            && $lawyer->offers('free_questions'), 403, 'An active approved lawyer with Free Questions enabled is required.');
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        return DB::transaction(function () use ($post, $request, $data) {
            $question = DB::table('community_posts')->where('section', 'advice')
                ->whereNull('hidden_at')->lockForUpdate()->find($post);
            abort_unless($question, 404);
            $own = DB::table('community_responses')->where('post_id', $post)
                ->where('user_id', $request->user()->id)->whereNull('hidden_at')
                ->latest('id')->lockForUpdate()->first();
            if (! $own) {
                return $this->respond($request, $post);
            }
            DB::table('community_responses')->where('id', $own->id)
                ->update(['body' => $data['body'], 'updated_at' => now()]);

            return ApiResponse::success(['id' => $own->id]);
        });
    }

    public function respond(Request $request, int $post): JsonResponse
    {
        $entry = DB::table('community_posts')->whereNull('hidden_at')->find($post);
        abort_unless($entry, 404);
        $advice = $entry->section === 'advice';
        abort_unless($advice ? $request->user()->hasRole('lawyer') : $entry->section === 'news', 403);
        abort_if($advice && $request->user()->lawyerProfile?->offers('free_questions') === false, 403, 'Free community questions are disabled in your service settings.');
        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'parent_id' => [$advice ? 'prohibited' : 'nullable', 'integer', Rule::exists('community_responses', 'id')->where('post_id', $post)],
        ]);
        $id = DB::table('community_responses')->insertGetId([...$data, 'user_id' => $request->user()->id, 'post_id' => $post, 'created_at' => now(), 'updated_at' => now()]);

        if ($advice && $entry->user_id !== $request->user()->id) {
            try {
                $owner = User::find($entry->user_id);
                if ($owner) {
                    app(NotificationService::class)->questionAnswered($owner, $post, $id);
                }
            } catch (\Throwable $error) {
                // A delivery outage must not cause the lawyer to post a duplicate answer.
                report($error);
            }
        }

        return ApiResponse::success(['id' => $id], status: 201);
    }

    /**
     * Public read-only list of advice questions and approved advocate answers.
     * Mirrors the public website visibility rules without exposing customer identity.
     */
    public function publicPosts(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:200'],
            'category' => ['nullable', Rule::in(self::ADVICE_CATEGORIES)],
            'sort' => ['nullable', Rule::in(['newest', 'oldest', 'replies'])],
            'status' => ['nullable', Rule::in(['Answered', 'Unanswered'])],
            'answered' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'between:1,20'],
        ]);
        $search = mb_substr(trim((string) ($filters['q'] ?? '')), 0, 200);
        $status = $filters['status'] ?? ($request->boolean('answered') ? 'Answered' : null);
        $sort = $filters['sort'] ?? ($status === 'Answered' ? 'answered' : 'newest');
        $perPage = (int) ($filters['per_page'] ?? 12);

        $publicAnswers = $this->publicAnswersQuery();
        $latestAnswer = (clone $publicAnswers)->whereColumn('a.post_id', 'q.id')->latest('a.id')->limit(1);

        $posts = $this->publicQuestionsQuery()
            ->when($search !== '', fn ($query) => $query->whereAny(['q.title', 'q.body'], 'ilike', '%'.addcslashes($search, '\\%_').'%'))
            ->when(isset($filters['category']), fn ($query) => $query->where('q.category', $filters['category']))
            ->when($status, fn ($query) => $query->whereExists(
                (clone $publicAnswers)->whereColumn('a.post_id', 'q.id')->selectRaw('1'), 'and', $status === 'Unanswered',
            ))
            ->select('q.id', 'q.title', 'q.body', 'q.category', 'q.public_name', 'q.public_state', 'q.created_at', 'q.views')
            ->selectSub((clone $publicAnswers)->whereColumn('a.post_id', 'q.id')->selectRaw('count(*)'), 'response_count')
            ->selectSub((clone $latestAnswer)->select('p.display_name'), 'answer_author')
            ->selectSub((clone $latestAnswer)->select('a.body'), 'answer_body')
            ->selectSub((clone $latestAnswer)->select('a.created_at'), 'answered_at')
            ->when($sort === 'answered', fn ($query) => $query->orderByDesc('answered_at'))
            ->when($sort === 'replies', fn ($query) => $query->orderByDesc('response_count'))
            ->orderBy('q.id', $sort === 'oldest' ? 'asc' : 'desc')
            ->simplePaginate($perPage);

        return ApiResponse::success($posts->toArray());
    }

    /**
     * Public read-only detail of one advice question with its approved advocate answers.
     */
    public function publicPost(int $post): JsonResponse
    {
        $question = $this->publicQuestionsQuery()
            ->where('q.id', $post)
            ->first(['q.id', 'q.title', 'q.body', 'q.category', 'q.public_name', 'q.public_state', 'q.created_at', 'q.views']);
        abort_if($question === null, 404);

        $answers = $this->publicAnswersQuery()
            ->where('a.post_id', $post)
            ->orderBy('a.id')
            ->get(['a.id', 'a.body', 'a.created_at', 'p.display_name as advocate', 'p.id as lawyer_profile_id']);

        return ApiResponse::success([
            'id' => $question->id,
            'title' => $question->title,
            'body' => $question->body,
            'category' => $question->category,
            'public_name' => $question->public_name,
            'public_state' => $question->public_state,
            'created_at' => $question->created_at,
            'views' => $question->views,
            'response_count' => $answers->count(),
            'answers' => $answers,
            'older' => $this->publicQuestionsQuery()->where('q.id', '<', $post)->orderByDesc('q.id')->first(['q.id', 'q.title']),
            'newer' => $this->publicQuestionsQuery()->where('q.id', '>', $post)->orderBy('q.id')->first(['q.id', 'q.title']),
        ]);
    }

    private function publicQuestionsQuery(): Builder
    {
        return DB::table('community_posts as q')
            ->where('q.section', 'advice')
            ->whereNull('q.hidden_at')
            ->where(fn ($query) => $query->whereNull('q.demo_key')->orWhere('q.demo_key', 'not like', 'community-preview-%'));
    }

    private function publicAnswersQuery(): Builder
    {
        return DB::table('community_responses as a')->whereNull('a.hidden_at')
            ->join('lawyer_profiles as p', 'p.user_id', '=', 'a.user_id')
            ->where('p.verification_status', 'approved')
            ->where('p.is_active', true);
    }
}
