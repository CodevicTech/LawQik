<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateAssignmentSettingsRequest;
use App\Models\AuditLog;
use App\Models\ConsultationReview;
use App\Models\Notification;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AdminService;
use App\Services\AssignmentSettingsService;
use App\Services\AuditService;
use App\Services\CatalogService;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdministrationController extends Controller
{
    /**
     * @var array<string, string>
     */
    private const ASSIGNMENT_DESCRIPTIONS = [
        'assignment.lawyer_response_timeout_seconds' => 'Seconds a lawyer has to respond to a consultation offer.',
        'assignment.customer_wait_timeout_seconds' => 'Seconds a customer has to decide on a wait request.',
        'assignment.max_attempts' => 'Maximum number of automatic assignment attempts per consultation.',
        'assignment.priority' => 'Priority boost for manually assigned consultations.',
        'assignment.auto_reassign_enabled' => 'Automatically search for another lawyer after a rejection or timeout.',
        'assignment.refund_rules' => 'Refund policy applied when automatic assignment fails.',
        'assignment.manual_assignment_enabled' => 'Allow administrators to assign or reassign consultations manually.',
    ];

    public function __construct(
        private readonly AdminService $adminService,
        private readonly AuditService $auditService,
        private readonly NotificationService $notificationService,
        private readonly AssignmentSettingsService $assignmentSettings,
    ) {}

    public function reviews(Request $request): View
    {
        $status = $request->string('status')->toString();

        $reviews = ConsultationReview::query()
            ->with(['customer', 'lawyerProfile', 'consultation'])
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('admin.administration.reviews', ['reviews' => $reviews, 'status' => $status]);
    }

    public function moderateReview(Request $request, ConsultationReview $review): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:hide,publish'],
        ]);

        $this->adminService->moderateReview(auth()->user(), $review, $data['decision']);

        return back()->with('success', 'Review '.($data['decision'] === 'hide' ? 'hidden' : 'published').'.');
    }

    public function notifications(Request $request): View
    {
        $status = $request->string('status')->toString();

        $notifications = Notification::query()
            ->with('user')
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('admin.administration.notifications', [
            'notifications' => $notifications,
            'status' => $status,
            'recipients' => User::query()->when($request->filled('recipient'), fn ($q) => $q->whereAny(['name','email','phone_e164'],'ilike','%'.$request->string('recipient')->limit(100).'%'))->orderBy('name')->limit(200)->get(['id', 'name', 'email']),
        ]);
    }

    public function sendNotification(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'title' => ['required', 'string', 'max:150','not_regex:/[\r\n]/'],
            'body' => ['required', 'string', 'max:2000'],
            'event_type' => ['required', 'string', 'max:80','regex:/^admin\.[a-z0-9_.-]+$/'],
            'channel' => ['sometimes', 'in:push,in_app,email'],
        ]);

        $user = User::query()->findOrFail((int) $data['user_id']);
        if (($data['channel'] ?? '') === 'email' && (! $user->email_verified_at || ! $user->email || in_array(config('mail.default'), ['log','array']))) {
            return back()->withErrors(['channel'=>'Use a verified address and configure email delivery first.']);
        }
        $notification = $this->notificationService->notify($user, $data['event_type'], $data['title'], $data['body'], [
            'sent_by_admin' => true,
        ], $data['channel'] ?? 'in_app');

        if (! $notification) {
            return back()->withErrors(['channel'=>'Delivery is disabled or the recipient opted out.']);
        }
        $this->auditService->record('notification.sent', User::class, $user->id, null,
            ['title' => $data['title'], 'event_type' => $data['event_type']], auth()->user());

        return back()->with('success', 'Notification queued for '.$user->name.'.');
    }

    public function auditLogs(Request $request): View
    {
        $action = $request->string('action')->toString();

        $logs = AuditLog::query()
            ->when($action !== '', fn ($query) => $query->where('action', 'ilike', '%'.$action.'%'))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('admin.administration.audit', ['logs' => $logs, 'action' => $action]);
    }

    public function appCustomisation(string $app, CatalogService $catalog): View
    {
        $contacts = SystemSetting::query()->find('app.'.$app.'.contacts')?->value ?? [];

        $cards = SystemSetting::query()->find('app.client.service_cards')?->value ?? [];

        $documentTypes = $app === 'client' ? $catalog->documentTypes(includeUnavailable: true) : [];
        $expertise = $app === 'client' ? $catalog->documentExpertise() : [];

        $documentPricing = $app === 'client' ? $catalog->documentReviewPricing() : [];

        return view('admin.administration.app-customisation', compact('app', 'contacts', 'cards', 'documentTypes', 'expertise', 'documentPricing'));
    }

    public function saveDocumentPricing(Request $request): RedirectResponse
    {
        $rules = [];
        for ($index = 0; $index < 3; $index++) {
            $rules["bands.$index.price"] = ['required', 'numeric', 'decimal:0,2', 'between:0.01,1000000'];
            $rules["bands.$index.margin"] = ['required', 'numeric', 'decimal:0,2', 'between:0,100'];
        }
        $bands = $request->validate($rules)['bands'];
        $pricing = [];
        for ($index = 0; $index < 3; $index++) {
            $pricing[] = [
                'price_minor' => (int) round($bands[$index]['price'] * 100),
                'margin_bps' => (int) round($bands[$index]['margin'] * 100),
            ];
        }
        $this->adminService->updateSetting($request->user(), 'app.client.document_review_pricing', [
            'value' => $pricing, 'description' => 'Document review pricing and platform margin', 'is_public' => false,
        ]);

        return back()->with('success', 'Document review prices saved.');
    }

    public function saveDocumentTypes(Request $request, CatalogService $catalog): RedirectResponse
    {
        $data = $request->validate([
            'type_count' => ['required', 'integer', 'min:0'],
            'types' => ['sometimes', 'array'],
            'types.*.name' => ['required', 'string', 'max:120', 'distinct:ignore_case'],
            'types.*.subcategory_id' => ['required', 'integer', Rule::in($catalog->documentExpertise()->keys()->all())],
        ]);
        $types = array_values($data['types'] ?? []);
        if (count($types) !== (int) $data['type_count']) {
            return back()->withErrors(['types' => 'The list was incomplete. Please try again.'])->withInput();
        }
        $this->adminService->updateSetting($request->user(), 'app.client.document_types', [
            'value' => $types, 'description' => 'Document review types', 'is_public' => true,
        ]);

        return back()->with('success', 'Document types saved.');
    }

    public function saveServiceCards(Request $request): RedirectResponse
    {
        $names = array_merge(...array_values(config('client_services')));
        $data = $request->validate([
            'cards' => ['required', 'array', 'size:'.count($names)],
            'cards.*.label' => ['nullable', 'string', 'max:30'],
            'cards.*.active' => ['required', 'boolean'],
            'cards.*.position' => ['required', 'integer', 'between:1,99'],
        ]);
        $cards = [];
        foreach ($names as $index => $name) {
            $key = Str::slug($name);
            $row = $data['cards'][$key] ?? null;
            abort_unless($row !== null, 422);
            $cards[$name] = [
                'label' => $row['label'] ?? $name,
                'active' => (bool) $row['active'],
                'position' => (int) $row['position'],
            ];
        }
        $this->adminService->updateSetting($request->user(), 'app.client.service_cards', [
            'value' => $cards, 'description' => 'Client service cards', 'is_public' => true,
        ]);

        return back()->with('success', 'Service cards saved. Refresh the client home screen to see the changes.');
    }

    public function saveAppCustomisation(Request $request, string $app): RedirectResponse
    {
        $contacts = $request->validate([
            'email' => ['nullable', 'email', 'max:254'],
            'whatsapp' => ['nullable', 'regex:/^\+[1-9][0-9]{6,14}$/'],
            'facebook' => ['nullable', 'url', 'max:2048'],
            'instagram' => ['nullable', 'url', 'max:2048'],
            'linkedin' => ['nullable', 'url', 'max:2048'],
            'youtube' => ['nullable', 'url', 'max:2048'],
            'x' => ['nullable', 'url', 'max:2048'],
            ...($app === 'client' ? ['download_url' => ['nullable', 'url:https', 'max:2048']] : []),
        ]);
        $this->adminService->updateSetting($request->user(), 'app.'.$app.'.contacts', [
            'value' => $contacts,
            'description' => ucfirst($app).' support contacts',
            'is_public' => true,
        ]);

        return back()->with('success', 'App links and contacts saved.');
    }

    public function settings(): View
    {
        return view('admin.administration.settings', [
            'settings' => $this->adminService->settings(),
        ]);
    }

    public function assignmentSettings(): View
    {
        return view('admin.administration.assignment-settings', [
            'values' => [
                'lawyer_response_timeout_seconds' => $this->assignmentSettings->int('assignment.lawyer_response_timeout_seconds', 30),
                'customer_wait_timeout_seconds' => $this->assignmentSettings->int('assignment.customer_wait_timeout_seconds', 45),
                'max_attempts' => $this->assignmentSettings->int('assignment.max_attempts', 5),
                'priority' => $this->assignmentSettings->int('assignment.priority', 0),
                'auto_reassign_enabled' => $this->assignmentSettings->bool('assignment.auto_reassign_enabled', true),
                'refund_rules' => json_encode(
                    $this->assignmentSettings->json('assignment.refund_rules', [
                        'refund_on_assignment_failure' => true,
                    ]),
                    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES,
                ) ?: '{}',
                'manual_assignment_enabled' => $this->assignmentSettings->bool('assignment.manual_assignment_enabled', true),
            ],
        ]);
    }

    public function updateAssignmentSettings(UpdateAssignmentSettingsRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $refundRules = json_decode((string) $data['refund_rules'], true);

        /** @var array<string, mixed> $values */
        $values = [
            'lawyer_response_timeout_seconds' => (int) $data['lawyer_response_timeout_seconds'],
            'customer_wait_timeout_seconds' => (int) $data['customer_wait_timeout_seconds'],
            'max_attempts' => (int) $data['max_attempts'],
            'priority' => (int) $data['priority'],
            'auto_reassign_enabled' => (bool) ($data['auto_reassign_enabled'] ?? false),
            'refund_rules' => is_array($refundRules) ? $refundRules : [],
            'manual_assignment_enabled' => (bool) ($data['manual_assignment_enabled'] ?? false),
        ];

        DB::transaction(function () use ($values): void {
            foreach ($values as $suffix => $value) {
                $key = 'assignment.'.$suffix;

                $this->adminService->updateSetting(auth()->user(), $key, [
                    'value' => $value,
                    'description' => self::ASSIGNMENT_DESCRIPTIONS[$key],
                    'is_public' => false,
                ]);
            }
        });

        return back()->with('success', 'Assignment settings saved.');
    }

    public function updateSetting(Request $request, string $setting): RedirectResponse
    {
        $data = $request->validate([
            'value' => ['required', 'string', 'max:10000'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'is_public' => ['sometimes', 'boolean'],
        ]);

        $decoded = json_decode($data['value'], true);
        $value = json_last_error() === JSON_ERROR_NONE ? $decoded : $data['value'];

        $this->adminService->updateSetting(auth()->user(), $setting, [
            'value' => $value,
            'description' => $data['description'] ?? null,
            'is_public' => (bool) ($data['is_public'] ?? false),
        ]);

        return back()->with('success', 'Setting saved successfully.');
    }

    public function adminUsers(Request $request): View
    {
        $search = $request->string('q')->toString();

        $users = User::query()
            ->whereHas('roles', fn ($query) => $query->whereIn('name', ['admin', 'staff', 'finance']))
            ->with('roles')
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('name', 'ilike', '%'.$search.'%')
                    ->orWhere('email', 'ilike', '%'.$search.'%');
            }))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('admin.administration.users', ['users' => $users, 'search' => $search]);
    }

    public function adminUser(User $user): View
    {
        $user->load('roles');

        return view('admin.administration.user', [
            'user' => $user,
            'roles' => Role::query()->orderBy('name')->get(),
        ]);
    }

    public function syncRoles(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', 'exists:roles,name'],
        ]);

        $this->adminService->syncRoles(auth()->user(), $user, $data['roles']);

        return back()->with('success', 'User roles updated.');
    }

    public function roles(): View
    {
        $roles = Role::query()->with('permissions')->orderBy('name')->get();
        $permissions = Permission::query()->orderBy('group')->orderBy('name')->get();

        return view('admin.administration.roles', [
            'roles' => $roles,
            'permissions' => $permissions,
        ]);
    }

    public function updateRolePermissions(Request $request, Role $role): RedirectResponse
    {
        $data = $request->validate([
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['integer', 'exists:permissions,id'],
        ]);

        $before = $role->permissions()->pluck('name')->all();
        $role->permissions()->sync($data['permissions'] ?? []);

        $this->auditService->record('role.permissions', Role::class, $role->id,
            ['permissions' => $before],
            ['permissions' => $role->permissions()->pluck('name')->all()], auth()->user());

        return back()->with('success', 'Role permissions updated.');
    }
}
