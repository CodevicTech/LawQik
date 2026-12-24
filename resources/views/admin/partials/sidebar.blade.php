<aside class="admin-sidebar" id="adminSidebar">
    <div class="brand">
        <div class="brand-mark">L</div>
        <div class="brand-text">
            <strong>LawQik</strong>
            <small>Operations Console</small>
        </div>
    </div>

    <nav>
        @if(!auth()->user()->hasRole('admin'))
            @include('admin.partials.staff')
        @else
        <div class="nav-label">Overview</div>
        <a class="nav-link {{ request()->is('admin') ? 'active' : '' }}" href="{{ url('/admin') }}">
            <i class="bi bi-speedometer2"></i><span>Action dashboard</span>
        </a>
        @foreach(['search'=>['Global search','search'],'overdue'=>['Overdue work','alarm'],'finance'=>['Financial overview','graph-up'],'risk'=>['Risk review','shield-exclamation'],'growth'=>['Business analytics','bar-chart'],'communications'=>['Communication centre','send'],'website'=>['Website content','window']] as $panelKey=>[$panelName,$panelIcon])
            <a class="nav-link {{ request()->is('admin/operations/'.$panelKey) ? 'active' : '' }}" href="{{ route('admin.operations',$panelKey) }}">
                <i class="bi bi-{{ $panelIcon }}"></i><span>{{ $panelName }}</span>
                @if($panelKey === 'overdue' && ($lateCount = app(\App\Http\Controllers\Admin\OperationsController::class)->overdueCount()))
                    <b class="badge rounded-pill bg-danger text-white ms-auto">{{ $lateCount }}</b>
                @endif
            </a>
        @endforeach
        <a class="nav-link {{ request()->is('admin/reports*') ? 'active' : '' }}" href="{{ url('/admin/reports') }}">
            <i class="bi bi-file-earmark-bar-graph"></i><span>Reports &amp; exports</span>
        </a>
        <a class="nav-link {{ request()->is('admin/audit-logs*') ? 'active' : '' }}" href="{{ url('/admin/audit-logs') }}">
            <i class="bi bi-journal-check"></i><span>Audit logs</span>
        </a>

        <div class="nav-label">People</div>
        <a class="nav-link {{ request()->is('admin/customers*') ? 'active' : '' }}" href="{{ url('/admin/customers') }}">
            <i class="bi bi-people"></i><span>Customers</span>
        </a>
        <a class="nav-link {{ request()->is('admin/lawyers*') && !request()->routeIs('admin.lawyers.payouts') ? 'active' : '' }}" href="{{ url('/admin/lawyers') }}">
            <i class="bi bi-person-badge"></i><span>Lawyers</span>
        </a>
        @if(auth()->user()->hasRole('admin'))
        <a class="nav-link {{ request()->routeIs('admin.lawyers.payouts')?'active':'' }}" href="{{ route('admin.lawyers.payouts') }}">
            <i class="bi bi-bank"></i><span>Payout approvals</span>
            @if($attention=\App\Models\PayoutAccount::where('is_verified',false)->count())
                <b class="badge rounded-pill bg-danger text-white ms-auto">{{ $attention }}</b>
            @endif
        </a>
        @endif
        <a class="nav-link {{ request()->is('admin/verifications*') ? 'active' : '' }}" href="{{ url('/admin/verifications') }}">
            <i class="bi bi-shield-check"></i><span>Verification queue</span>
            @if($attention = \App\Models\LawyerProfile::whereIn('verification_status',['draft','submitted','under_review'])->count())
                <b class="badge rounded-pill bg-danger text-white ms-auto">{{ $attention }}</b>
            @endif
        </a>
        <a class="nav-link {{ request()->is('admin/admin-users*') ? 'active' : '' }}" href="{{ url('/admin/admin-users') }}">
            <i class="bi bi-person-lock"></i><span>Admin users &amp; roles</span>
        </a>

        <div class="nav-label">Catalog</div>
        <a class="nav-link {{ request()->is('admin/categories*') ? 'active' : '' }}" href="{{ url('/admin/categories') }}">
            <i class="bi bi-diagram-3"></i><span>Expertise categories</span>
        </a>
        <a class="nav-link {{ request()->is('admin/subcategories*') ? 'active' : '' }}" href="{{ url('/admin/subcategories') }}">
            <i class="bi bi-list-nested"></i><span>Subcategories</span>
        </a>
        <a class="nav-link {{ request()->is('admin/states*') ? 'active' : '' }}" href="{{ url('/admin/states') }}">
            <i class="bi bi-geo-alt"></i><span>States, districts, cities</span>
        </a>
        <a class="nav-link {{ request()->is('admin/pricing*') ? 'active' : '' }}" href="{{ url('/admin/pricing') }}">
            <i class="bi bi-cash-coin"></i><span>Consultation pricing</span>
        </a>
        @if(auth()->user()->hasRole('admin'))
        <a class="nav-link {{ request()->routeIs('admin.agent.*')?'active':'' }}" href="{{ route('admin.agent.index') }}">
            <i class="bi bi-robot"></i><span>AI Management</span>
        </a>
        @endif
        <a class="nav-link {{ request()->is('admin/ai-credits*') ? 'active' : '' }}" href="{{ route('admin.ai-credits.index') }}">
            <i class="bi bi-stars"></i><span>AI credit packages</span>
        </a>
        <a class="nav-link {{ request()->is('admin/service-fees*') ? 'active' : '' }}" href="{{ url('/admin/service-fees') }}">
            <i class="bi bi-receipt"></i><span>Service fees</span>
        </a>
        <a class="nav-link {{ request()->is('admin/consultation-packages*') ? 'active' : '' }}" href="{{ url('/admin/consultation-packages') }}">
            <i class="bi bi-clock-history"></i><span>Fixed session packages</span>
        </a>

        <div class="nav-label">Consultations</div>
        @if(auth()->user()->hasRole('admin'))
            <a class="nav-link {{ request()->routeIs('admin.orders.index') && request()->boolean('unassigned') ? 'active' : '' }}" href="{{ route('admin.orders.index',['unassigned'=>1]) }}">
                <i class="bi bi-person-plus"></i><span>Assign orders</span>
                @if($waiting=\App\Models\ServiceOrder::needsLawyer()->count() + \App\Models\Consultation::manualOrders()->whereNull('lawyer_profile_id')->whereIn('status',['awaiting_assignment','offer_sent','waiting_customer_decision'])->whereHas('payments',fn($p)=>$p->whereIn('status',['captured','partially_refunded']))->count())
                    <b class="badge rounded-pill bg-danger ms-auto">{{ $waiting }}</b>
                @endif
            </a>
            <a class="nav-link {{ request()->routeIs('admin.orders.*') && !request()->boolean('unassigned') ? 'active' : '' }}" href="{{ route('admin.orders.index') }}">
                <i class="bi bi-list-ul"></i><span>All orders</span>
            @if($attention = \App\Models\Consultation::whereIn('status',['awaiting_assignment','offer_sent','waiting_customer_decision','disputed','assignment_failed'])->count() + \App\Models\ServiceOrder::where('status','paid')->count())
                <b class="badge rounded-pill bg-danger text-white ms-auto">{{ $attention }}</b>
            @endif
            </a>
            <a class="nav-link {{ request()->routeIs('admin.paid-orders.*') ? 'active' : '' }}" href="{{ route('admin.paid-orders.index') }}">
                <i class="bi bi-receipt-cutoff"></i><span>Paid orders</span>
            </a>
            <a class="nav-link {{ request()->routeIs('admin.pricing.base*') ? 'active' : '' }}" href="{{ route('admin.pricing.base') }}">
                <i class="bi bi-currency-rupee"></i><span>Base session prices</span>
            </a>
        @endif
        <a class="nav-link {{ request()->is('admin/appointments*') ? 'active' : '' }}" href="{{ url('/admin/appointments') }}">
            <i class="bi bi-calendar-event"></i><span>Appointments</span>
        </a>
        <a class="nav-link {{ request()->is('admin/instant*') ? 'active' : '' }}" href="{{ url('/admin/instant') }}">
            <i class="bi bi-lightning-charge"></i><span>Instant monitoring</span>
        </a>
        <a class="nav-link {{ request()->is('admin/consultations*') ? 'active' : '' }}" href="{{ url('/admin/consultations') }}">
            <i class="bi bi-chat-square-text"></i><span>Consultation history</span>
        </a>
        <a class="nav-link {{ request()->is('admin/written-advice*') ? 'active' : '' }}" href="{{ url('/admin/written-advice') }}">
            <i class="bi bi-file-earmark-text"></i><span>Written advice</span>
        </a>
        <a class="nav-link {{ request()->is('admin/document-analysis*') ? 'active' : '' }}" href="{{ url('/admin/document-analysis') }}">
            <i class="bi bi-file-earmark-break"></i><span>Document analysis</span>
        </a>
        <a class="nav-link {{ request()->is('admin/drafting*') ? 'active' : '' }}" href="{{ url('/admin/drafting') }}">
            <i class="bi bi-pencil-square"></i><span>Drafting &amp; approvals</span>
        </a>
        <a class="nav-link {{ request()->is('admin/reviews*') ? 'active' : '' }}" href="{{ url('/admin/reviews') }}">
            <i class="bi bi-stars"></i><span>Reviews &amp; ratings</span>
        </a>

        <div class="nav-label">Finance</div>
        <a class="nav-link {{ request()->is('admin/payments*') ? 'active' : '' }}" href="{{ url('/admin/payments') }}">
            <i class="bi bi-credit-card"></i><span>Payments</span>
        </a>
        <a class="nav-link {{ request()->is('admin/refunds*') ? 'active' : '' }}" href="{{ url('/admin/refunds') }}">
            <i class="bi bi-arrow-return-left"></i><span>Refunds</span>
        </a>
        <a class="nav-link {{ request()->is('admin/commission*') ? 'active' : '' }}" href="{{ url('/admin/commission') }}">
            <i class="bi bi-percent"></i><span>Platform commission</span>
        </a>
        <a class="nav-link {{ request()->is('admin/earnings*') ? 'active' : '' }}" href="{{ url('/admin/earnings') }}">
            <i class="bi bi-wallet2"></i><span>Lawyer earnings</span>
        </a>
        <a class="nav-link {{ request()->is('admin/withdrawals*') ? 'active' : '' }}" href="{{ url('/admin/withdrawals') }}">
            <i class="bi bi-bank"></i><span>Withdrawal requests</span>
            @if($attention = \App\Models\WithdrawalRequest::whereIn('status',['requested','reviewing','approved'])->count())
                <b class="badge rounded-pill bg-danger text-white ms-auto">{{ $attention }}</b>
            @endif
        </a>
        <a class="nav-link {{ request()->is('admin/reconciliations*') ? 'active' : '' }}" href="{{ url('/admin/reconciliations') }}">
            <i class="bi bi-clipboard-check"></i><span>Reconciliation</span>
        </a>

        <div class="nav-label">Support &amp; content</div>
        <a class="nav-link {{ request()->is('admin/complaints*') ? 'active' : '' }}" href="{{ url('/admin/complaints') }}">
            <i class="bi bi-exclamation-octagon"></i><span>Complaints</span>
            @if($attention = \App\Models\Dispute::whereIn('status',['open','investigating'])->count())
                <b class="badge rounded-pill bg-danger text-white ms-auto">{{ $attention }}</b>
            @endif
        </a>
        <a class="nav-link {{ request()->is('admin/tickets*') ? 'active' : '' }}" href="{{ url('/admin/tickets') }}">
            <i class="bi bi-life-preserver"></i><span>Support tickets</span>
            @if($attention = \App\Models\Ticket::whereIn('status',['open','pending'])->count())
                <b class="badge rounded-pill bg-danger text-white ms-auto">{{ $attention }}</b>
            @endif
        </a>
        <a class="nav-link {{ request()->is('admin/notifications*') ? 'active' : '' }}" href="{{ url('/admin/notifications') }}">
            <i class="bi bi-bell"></i><span>Notifications</span>
        </a>
        <a class="nav-link {{ request()->is('admin/offers*') ? 'active' : '' }}" href="{{ url('/admin/offers') }}">
            <i class="bi bi-tag"></i><span>Offers &amp; coupons</span>
        </a>
        <a class="nav-link {{ request()->is('admin/sources*') ? 'active' : '' }}" href="{{ url('/admin/sources') }}">
            <i class="bi bi-journal-bookmark"></i><span>AI legal sources</span>
        </a>
        @if(auth()->user()->hasRole('admin'))
        <a class="nav-link {{ request()->routeIs('admin.free-questions.*') ? 'active' : '' }}" href="{{ route('admin.free-questions.index') }}">
            <i class="bi bi-chat-left-text"></i><span>Free Q&A</span>
            @if($attention = \Illuminate\Support\Facades\DB::table('community_reports')->whereNull('resolved_at')->distinct()->count('post_id'))
                <b class="badge rounded-pill bg-danger text-white ms-auto">{{ $attention }}</b>
            @endif
        </a>
        <a class="nav-link" href="{{ route('admin.publications.index') }}"><i class="bi bi-newspaper"></i><span>Legal publications</span></a>
        @endif
        <a class="nav-link {{ request()->is('admin/banners*') && ! in_array(request('placement'), ['website_hero', 'website_banner'], true) ? 'active' : '' }}" href="{{ url('/admin/banners') }}">
            <i class="bi bi-image"></i><span>Homepage banners</span>
        </a>
        <a class="nav-link {{ request('placement') === 'website_hero' ? 'active' : '' }}" href="{{ route('admin.banners.index', ['placement' => 'website_hero']) }}">
            <i class="bi bi-window"></i><span>Website hero images</span>
        </a>
        <a class="nav-link {{ request('placement') === 'website_banner' ? 'active' : '' }}" href="{{ route('admin.banners.index', ['placement' => 'website_banner']) }}">
            <i class="bi bi-images"></i><span>Website banners</span>
        </a>
        <a class="nav-link {{ request()->is('admin/faqs*') ? 'active' : '' }}" href="{{ url('/admin/faqs') }}">
            <i class="bi bi-question-circle"></i><span>FAQs &amp; pages</span>
        </a>

        <div class="nav-label">App customisation</div>
        @if(auth()->user()->hasRole('admin'))
            @foreach (['client' => 'Client app', 'lawyer' => 'Lawyer app'] as $app => $label)
                <a class="nav-link {{ request()->route('app') === $app ? 'active' : '' }}" href="{{ route('admin.apps.customisation', $app) }}">
                    <i class="bi bi-phone"></i><span>{{ $label }}</span>
                </a>
            @endforeach
        @endif
        <div class="nav-label">System</div>
        <a class="nav-link {{ request()->is('admin/settings') ? 'active' : '' }}" href="{{ route('admin.settings.index') }}">
            <i class="bi bi-sliders2"></i><span>Platform settings</span>
        </a>
        <a class="nav-link {{ request()->is('admin/settings/assignment*') ? 'active' : '' }}" href="{{ route('admin.settings.assignment') }}">
            <i class="bi bi-shuffle"></i><span>Assignment settings</span>
        </a>
        <a class="nav-link" href="{{ route('admin.api-settings.index') }}#smtp">
            <i class="bi bi-envelope"></i><span>SMTP email</span>
        </a>
        <a class="nav-link {{ request()->is('admin/api-settings*') ? 'active' : '' }}" href="{{ route('admin.api-settings.index') }}">
            <i class="bi bi-hdd-network"></i><span>API service</span>
        </a>
        <a class="nav-link {{ request()->is('admin/lawyer-price-requests*') ? 'active' : '' }}" href="{{ route('admin.lawyer-price-requests.index') }}">
            <i class="bi bi-cash-stack"></i><span>Lawyer price requests</span>
            @if($attention = \App\Models\LawyerPriceChangeRequest::where('status','pending')->count())
                <b class="badge rounded-pill bg-danger text-white ms-auto">{{ $attention }}</b>
            @endif
        </a>
        @if (auth()->user()->hasRole('admin'))
            <a class="nav-link {{ request()->routeIs('admin.active-sessions.index') ? 'active' : '' }}" href="{{ route('admin.active-sessions.index') }}">
                <i class="bi bi-activity"></i><span>Active sessions</span>
            </a>
            <a class="nav-link {{ request()->is('admin/lawyer-service-requests*') ? 'active' : '' }}" href="{{ route('admin.lawyer-service-requests.index') }}">
                <i class="bi bi-list-check"></i><span>Lawyer service requests</span>
            @if($attention = \App\Models\LawyerServiceRequest::where('status','pending')->count())
                <b class="badge rounded-pill bg-danger text-white ms-auto">{{ $attention }}</b>
            @endif
            </a>
        @endif
        <a class="nav-link {{ request()->is('admin/pricing/minimum*') ? 'active' : '' }}" href="{{ route('admin.pricing.minimum') }}">
            <i class="bi bi-cash-coin"></i><span>Chat minimum price</span>
        </a>
        @endif
    </nav>
</aside>
