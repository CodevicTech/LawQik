<a class="nav-link" href="{{ url('/admin') }}">My workspace</a>
@foreach(['ticket.manage'=>['tickets'=>'Support tickets','complaints'=>'Complaints'],'lawyer.verify'=>['verifications'=>'Verification queue'],'community.moderate'=>['free-questions'=>'Free Q&A','reviews'=>'Reviews'],'payment.view'=>['payments'=>'Payments','refunds'=>'Refunds'],'payout.review'=>['withdrawals'=>'Withdrawals'],'ledger.view'=>['earnings'=>'Earnings'],'audit.view'=>['audit-logs'=>'Audit logs'],'service_order.view'=>['customers'=>'Customers','lawyers'=>'Lawyers','consultations'=>'Consultations'],'written_advice.view'=>['written-advice'=>'Written advice']] as $ability=>$links)
    @if(auth()->user()->hasPermissionTo($ability))
        @foreach($links as $slug=>$caption)
            <a class="nav-link" href="{{ url('/admin/'.$slug) }}">{{ $caption }}</a>
        @endforeach
    @endif
@endforeach
