<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiConversation;
use App\Models\AiUsageLog;
use App\Models\SystemSetting;
use App\Services\AiAssistantService;
use App\Services\ApiServiceSettingsService;
use App\Services\AuditService;
use App\Services\CreditService;
use App\Services\LegalAgent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AiManagementController extends Controller
{
    public function __construct(private AuditService $audit) {}

    public function index(Request $request, CreditService $credits)
    {
        $agent = LegalAgent::settings();
        $library = LegalAgent::library();
        $limits = ['free_questions' => config('ai.free_questions', 3), 'daily_question_limit' => config('ai.daily_question_limit', 20), 'followup_limit' => 2];
        foreach ($limits as $k => $v) {
            $limits[$k] = $credits->settingInt('ai.'.$k, $v);
        }
        $usage = AiUsageLog::where('created_at', '>=', now('Asia/Kolkata')->startOfMonth()->utc())
            ->selectRaw('status, count(*) as total, sum(prompt_tokens) as input_count, sum(completion_tokens) as output_count')->groupBy('status')->get();
        $threads = AiConversation::with('user')->whereHas('messages')
            ->when($request->filled('search'), fn ($q) => $q->whereHas('user', fn ($u) => $u->where('email', 'ilike', '%'.$request->string('search').'%')->orWhere('name', 'ilike', '%'.$request->string('search').'%')))
            ->latest('updated_at')->paginate(12)->withQueryString()->fragment('history');
        $ready = filled(config('ai.api_key')) && rtrim((string) config('ai.base_url'), '/') === LegalAgent::URL;

        return view('admin.ai-management', compact('agent', 'library', 'limits', 'usage', 'threads', 'ready'));
    }

    private function save(string $key, array $value): void
    {
        SystemSetting::updateOrCreate(['key' => $key], ['value' => $value, 'is_public' => false, 'updated_by' => auth()->id(), 'description' => 'AI Management']);
    }

    public function update(Request $request, ApiServiceSettingsService $settings)
    {
        $data = $request->validate([
            'name' => 'required|string|max:70', 'tone' => 'required|string|max:120', 'instructions' => 'required|string|max:6000',
            'languages' => 'required|array|min:1', 'languages.*' => 'in:en,hi', 'max_tokens' => 'required|integer|between:256,4096',
            'input_rate' => 'required|numeric|between:0,1000000', 'output_rate' => 'required|numeric|between:0,1000000',
            'free_questions' => 'required|integer|between:0,10000', 'daily_question_limit' => 'required|integer|between:1,1000',
            'followup_limit' => 'required|integer|in:2,3', 'model' => ['required', 'regex:/^[a-zA-Z0-9._-]{2,80}$/'],
            'password' => 'nullable|string|max:500',
        ]);
        $key = trim((string) ($data['password'] ?? ''));
        if ($key !== '' && ! preg_match('/^sk-[a-zA-Z0-9_-]{15,}$/D', $key)) {
            return back()->withErrors(['key' => 'Enter an OpenAI API key, or leave the key empty to retain the current value.']);
        }
        if ($key === '' && filled(config('ai.api_key')) && rtrim((string) config('ai.base_url'), '/') !== LegalAgent::URL) {
            return back()->withErrors(['key' => 'Enter a new OpenAI key to switch providers.']);
        }
        DB::transaction(function () use ($data, $request, $settings, $key) {
            $agent = array_intersect_key($data, LegalAgent::settings());
            $agent['enabled'] = $request->boolean('enabled');
            $agent['strict'] = $request->boolean('strict');
            $this->save('ai.agent', $agent);
            foreach (['free_questions', 'daily_question_limit', 'followup_limit'] as $k) {
                $this->save('ai.'.$k, ['value' => (int) $data[$k]]);
            }
            $settings->update(['ai.provider' => 'openai_compatible', 'ai.base_url' => LegalAgent::URL, 'ai.model' => $data['model'], 'ai.api_key' => $key], $request->user());
            $this->audit->record('ai.agent.updated', SystemSetting::class, null, null, ['enabled' => $agent['enabled'], 'model' => $data['model']]);
        });

        return back()->with('success', 'AI settings saved for the website and apps.');
    }

    public function history(AiConversation $conversation)
    {
        $this->audit->record('ai.history.viewed', AiConversation::class, $conversation->id);

        return response()->view('admin.ai-thread', ['thread' => $conversation->load(['user', 'messages'])])->header('Cache-Control', 'private, no-store');
    }

    public function test(Request $request, AiAssistantService $assistant, LegalAgent $agent)
    {
        $data = $request->validate(['question' => 'required|string|max:1200']);
        try {
            if (LegalAgent::settings()['strict'] && $assistant->isOutOfScope($data['question'])) {
                return back()->with('agent_test', 'Refused by the keyword filter. No request was sent to OpenAI.');
            }
            $result = $agent->respond($assistant->systemPrompt(LegalAgent::settings()['languages'][0], $assistant->sources(LegalAgent::settings()['languages'][0])), $data['question']);

            return back()->with('agent_test', $result['refused'] ? 'Refused as outside the legal scope.' : $result['text']);
        } catch (\App\Exceptions\ApiException $exception) {
            return back()->withErrors(['ai' => \App\Services\OpenAiFailure::guidance($exception)]);
        } catch (\Throwable) {
            return back()->withErrors(['ai' => 'OpenAI test failed. Check the server logs.']);
        }
    }

    public function upload(Request $request)
    {
        $request->validate(['pdf' => 'required|file|mimes:pdf|max:10240', 'public_reference' => 'accepted']);

        return $this->changeLibrary(function ($client, $library) use ($request) {
            $pdf = $request->file('pdf');
            if (! $library['store']) {
                $library['store'] = $client->post('vector_stores', ['name' => 'LawQik legal references'])->throw()->json('id');
                if (! $library['store']) {
                    throw new \RuntimeException;
                }
                $this->save('ai.library', $library);
            }
            $name = mb_substr(basename($pdf->getClientOriginalName()), 0, 140);
            $id = LegalAgent::client()->attach('file', $pdf->get(), $name)->post('files', ['purpose' => 'assistants'])->throw()->json('id');
            if (! $id) {
                throw new \RuntimeException;
            }
            try {
                $status = $client->post('vector_stores/'.$library['store'].'/files', ['file_id' => $id])->throw()->json('status');
            } catch (\Throwable $error) {
                $client->delete('files/'.$id);
                throw $error;
            }
            $library['files'][$id] = ['name' => $name, 'status' => $status, 'added' => now('Asia/Kolkata')->format('d M Y H:i')];

            return $library;
        });
    }

    public function refresh()
    {
        return $this->changeLibrary(function ($client, $library) {
            if ($library['store']) {
                $rows = $client->get('vector_stores/'.$library['store'].'/files', ['limit' => 100])->throw()->json('data');
                foreach ($rows as $row) {
                    if (isset($library['files'][$row['id']])) {
                        $library['files'][$row['id']]['status'] = $row['status'];
                    }
                }
            }

            return $library;
        });
    }

    public function remove(string $file)
    {
        return $this->changeLibrary(function ($client, $library) use ($file) {
            if (! isset($library['files'][$file])) {
                throw new \RuntimeException;
            }
            $client->delete('files/'.$file)->throw();
            unset($library['files'][$file]);

            return $library;
        });
    }

    private function changeLibrary(callable $operation)
    {
        try {
            Cache::lock('ai-library-change', 180)->block(3, function () use ($operation) {
                $library = $operation(LegalAgent::client(), LegalAgent::library());
                $this->save('ai.library', $library);
                $this->audit->record('ai.library.updated', SystemSetting::class, null, null, ['file_ids' => array_keys($library['files'])]);
            });

            return back()->with('success','Knowledge library updated. Refresh to check indexing.');
        } catch (\Throwable) {
            return back()->withErrors(['library' => 'OpenAI library update failed. Check your project key and file permissions, then retry.']);
        }
    }
}
