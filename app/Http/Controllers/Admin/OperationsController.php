<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{Consultation, Dispute, LawyerProfile, LawyerServiceRequest, Payment, ServiceOrder, SystemSetting, Ticket, User, WithdrawalRequest};
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OperationsController extends Controller
{
    public const SECTIONS = [
        'services'=>'Choose a legal service', 'business-services'=>'Business services',
        'how-it-works'=>'How it works', 'insights'=>'Ways to get legal help',
        'advocates'=>'Find an advocate', 'community'=>'Free legal Q&A',
        'get-the-app'=>'Get the LawQik app', 'common-questions'=>'Common questions',
    ];
    public const MENU = ['services'=>'Services','lawyers'=>'Find Lawyers','qa'=>'Free Q&A','process'=>'How it works','guides'=>'Service guides'];

    private function late()
    {
        $calls = Consultation::query()->selectRaw("public_id, 'consultation' as kind, status, updated_at")
            ->where(function ($q) {
                $q->whereIn('status',['assignment_failed','disputed'])
                  ->orWhere(fn ($q) => $q->whereIn('status',['awaiting_assignment','offer_sent','waiting_customer_decision'])
                    ->whereRaw("coalesce((metadata->>'business_callback_due_at')::timestamptz, scheduled_at, created_at + interval '5 minutes') < current_timestamp"))
                  ->orWhere(fn ($q) => $q->where('status','accepted')->whereNull('started_at')
                    ->whereRaw("coalesce(scheduled_at, accepted_at) < current_timestamp - interval '10 minutes'"));
            })->toBase();
        $orders = DB::table('service_orders as s')->leftJoin('written_advice_orders as w','w.service_order_id','=','s.id')
            ->selectRaw("s.public_id, s.service_type as kind, s.status, s.updated_at")
            ->whereIn('s.status',['paid','in_progress'])
            ->whereRaw("coalesce(case when w.status in ('assigned','awaiting_lawyer') then w.response_deadline_at end, w.delivery_deadline_at,s.expires_at,s.paid_at + interval '24 hours') < current_timestamp");
        return DB::query()->fromSub($calls->unionAll($orders),'late');
    }

    public function overdueCount(): int
    {
        return request()->attributes->get('overdueCount') ?? tap($this->late()->count(),
            fn ($count) => request()->attributes->set('overdueCount', $count));
    }

    public function queues(): array
    {
        return [
            ['Overdue or blocked','operations/overdue',$this->overdueCount(),'alarm'],
            ['Open tickets','tickets',Ticket::whereIn('status',['open','pending'])->count(),'life-preserver'],
            ['Orders to review','orders?attention=1',Consultation::whereIn('status',['awaiting_assignment','offer_sent','waiting_customer_decision','disputed','assignment_failed'])->count()+ServiceOrder::where('status','paid')->count(),'receipt'],
            ['Lawyer applications','verifications',LawyerProfile::whereIn('verification_status',['draft','submitted','under_review'])->count(),'person-check'],
            ['Service requests','lawyer-service-requests',LawyerServiceRequest::where('status','pending')->count(),'list-check'],
            ['Reported discussions','free-questions?flagged=1',DB::table('community_reports')->whereNull('resolved_at')->distinct()->count('post_id'),'flag'],
            ['Payout requests','withdrawals',WithdrawalRequest::whereIn('status',['requested','reviewing','approved'])->count(),'bank'],
            ['Complaints','complaints',Dispute::whereIn('status',['open','investigating'])->count(),'shield-exclamation'],
            ['Price requests','lawyer-price-requests',\App\Models\LawyerPriceChangeRequest::where('status','pending')->count(),'currency-rupee'],
        ];
    }

    private function search(string $term): array
    {
        $results = [];
        if (mb_strlen($term)<2) return [];
        $like = '%'.addcslashes($term, '\\%_').'%';
        $person = fn ($q) => $q->whereAny(['name','email','phone_e164','username','public_id'],'ilike',$like);
        $users = User::query()->where($person);
        $profiles = LawyerProfile::query()->where(fn ($q) => $q->whereAny(['display_name','bar_registration_number'],'ilike',$like)->orWhereHas('user',$person));
        foreach ((clone $users)->where('account_type','customer')->limit(25)->get() as $u) {
            $results[]=['Customer',$u->name,$u->email ?? $u->phone_e164,route('admin.customers.show',$u)];
        }
        foreach ((clone $profiles)->with('user')->limit(25)->get() as $p) {
            $results[]=['Lawyer',$p->display_name,$p->user?->email,route('admin.lawyers.show',$p)];
        }
        foreach (['Consultation'=>[Consultation::class,'admin.consultations.show'],'Service order'=>[ServiceOrder::class,'admin.orders.service'],'Payment'=>[Payment::class,'admin.payments.show'],'Ticket'=>[Ticket::class,'admin.tickets.show']] as $label=>[$model,$route]) {
            $columns = match ($label) {
                'Payment'=>['public_id','provider_order_id','provider_payment_id'],
                'Ticket'=>['public_id','subject'],
                default=>['public_id'],
            };
            $query=$model::query()->where(fn ($q) => $q->whereAny($columns,'ilike',$like)
                ->orWhereIn($label==='Ticket'?'user_id':'customer_id',(clone $users)->select('id'))
                ->when($label==='Consultation',fn ($q)=>$q->orWhereIn('lawyer_profile_id',(clone $profiles)->select('id'))));
            foreach ($query->latest()->limit(25)->get() as $row) {
                $results[]=[$label,$row->public_id,$row->status,route($route,$row)];
            }
        }
        return $results;
    }

    public function panel(Request $request, string $panel)
    {
        $request->validate(['term'=>'nullable|string|max:100','days'=>'nullable|in:7,30,90,365']);
        $days=$request->integer('days') ?: 30;
        $since=now('Asia/Kolkata')->startOfDay()->subDays($days-1)->utc();
        $cards=$rows=[];
        $pages=$expenses=null;
        $paid=Payment::whereIn('status',['captured','partially_refunded','refunded'])->where('captured_at','>=',$since)->where('currency','INR');
        $money=fn ($n)=>'₹'.number_format($n/100,2);
        if ($panel==='search') {
            $rows=$this->search(trim((string)$request->input('term')));
        } elseif ($panel==='overdue') {
            $pages=$this->late()->orderBy('updated_at')->paginate(40);
            foreach ($pages as $r) {
                $rows[]=[$r->kind,$r->public_id,$r->status.' · updated '.\Carbon\Carbon::parse($r->updated_at)->tz('Asia/Kolkata')->format('d M H:i').' IST',
                    route($r->kind==='consultation'?'admin.consultations.show':'admin.orders.service',$r->public_id)];
            }
        } elseif ($panel==='finance') {
            $gross=(clone $paid)->sum('total_minor');
            $refunds=DB::table('refunds')->where('currency','INR')->where('status','completed')->where('processed_at','>=',$since)->sum('amount_minor');
            $commission=DB::table('ledger_entries as e')->join('ledger_accounts as a','a.id','=','e.ledger_account_id')
                ->where('e.currency','INR')->where('a.code','platform_commission')->where('e.created_at','>=',$since)
                ->selectRaw("coalesce(sum(case when direction='credit' then amount_minor else -amount_minor end),0) as balance")->first()->balance;
            $costs=DB::table('operating_expenses')->whereNull('voided_at')->whereBetween('spent_on',[
                $since->copy()->tz('Asia/Kolkata')->toDateString(),now('Asia/Kolkata')->toDateString(),
            ]);
            $totalCosts=(clone $costs)->sum('amount_minor');
            $expenses=$costs->orderByDesc('spent_on')->orderByDesc('id')->paginate(15)->withQueryString();
            $cards=['Operating expenses'=>$money($totalCosts),'Estimated operating profit'=>$money($commission-$totalCosts),'Captured payments'=>$money($gross),'Completed refunds'=>$money($refunds),'Net collections'=>$money($gross-$refunds),
                'Net commission'=>$money($commission),'Payouts sent'=>$money(WithdrawalRequest::where('currency','INR')->where('status','paid')->where('paid_at','>=',$since)->sum('net_minor')),
                'Outstanding withdrawals · all dates'=>$money(WithdrawalRequest::where('currency','INR')->whereIn('status',['requested','reviewing','approved'])->sum('net_minor'))];
            foreach (['payments','refunds','earnings','withdrawals','reconciliations'] as $key) $rows[]=['Finance',ucfirst($key),'View records',url('/admin/'.$key)];
        } elseif ($panel==='growth') {
            $customers=User::where('account_type','customer')->where('created_at','>=',$since);
            $total=(clone $customers)->count();
            $buyers=(clone $paid)->whereIn('customer_id',$customers->select('id'))->distinct()->count('customer_id');
            $cards=['New customers'=>$total,'New lawyers'=>LawyerProfile::where('created_at','>=',$since)->count(),'New customers who paid'=>$buyers,
                'Registration to payment'=>$total?round(100*$buyers/$total,1).'%':'—'];
            $calls=Consultation::query()->join('consultation_types as t','t.id','=','consultations.consultation_type_id')
                ->where('consultations.created_at','>=',$since)->selectRaw("coalesce(price_snapshot->'rules'->'custom_service'->>'title',price_snapshot->'rules'->'document_review'->>'type',t.name) as service")->toBase();
            $services=DB::table('service_orders')->where('created_at','>=',$since)->selectRaw('service_type as service');
            foreach (DB::query()->fromSub($calls->unionAll($services),'bookings')->selectRaw('service,count(*) as total')->groupBy('service')->orderByDesc('total')->limit(20)->get() as $r) {
                $rows[]=['Bookings',$r->service,$r->total.' orders including unpaid',url('/admin/orders')];
            }
        } elseif ($panel==='risk') {
            foreach ([
                'Failed payments'=>Payment::where('status','failed')->where('created_at','>=',$since)->selectRaw('customer_id as person,count(*) as n')->groupBy('customer_id')->havingRaw('count(*) >= 5'),
                'Refunded payments'=>Payment::whereIn('status',['refunded','partially_refunded'])->where('captured_at','>=',$since)->selectRaw('customer_id as person,count(*) as n')->groupBy('customer_id')->havingRaw('count(*) >= 3'),
                'Bookings in one hour'=>Consultation::where('created_at','>=',now()->subHour())->selectRaw('customer_id as person,count(*) as n')->groupBy('customer_id')->havingRaw('count(*) >= 6'),
                'Reported questions'=>DB::table('community_reports as r')->join('community_posts as p','p.id','=','r.post_id')->whereNull('r.resolved_at')->where('r.answer_id',0)->selectRaw('p.user_id as person,count(distinct p.id) as n')->groupBy('p.user_id')->havingRaw('count(distinct p.id) >= 2'),
            ] as $rule=>$query) {
                $hits=$query->orderByDesc('n')->limit(50)->pluck('n','person');
                foreach (User::whereIn('id',$hits->keys())->where('account_type','customer')->get() as $u) $rows[]=[$rule,$u->name,$hits[$u->id].' occurrences',route('admin.customers.show',$u)];
            }
            $suspects=DB::table('community_reports as r')->join('community_responses as a','a.id','=','r.answer_id')->join('lawyer_profiles as l','l.user_id','=','a.user_id')
                ->whereNull('r.resolved_at')->selectRaw('l.id,l.display_name,count(distinct a.id) as n')->groupBy('l.id','l.display_name')->havingRaw('count(distinct a.id)>=2')->limit(50)->get();
            foreach ($suspects as $p) $rows[]=['Reported answers',$p->display_name,$p->n.' answers',route('admin.lawyers.show',$p->id)];
        } elseif ($panel==='communications') {
            $cards=['Push'=>\App\Services\NotificationService::mobilePushEnabled()?'Configured':'Setup required',
                'Email'=>in_array(config('mail.default'),['log','array'])?'Setup required':'Transport configured',
                'Failed deliveries'=>DB::table('notifications')->where('status','failed')->count()];
        }
        $content=$panel==='website' ? (SystemSetting::find('website.editor')?->value ?? []) : [];
        return view('admin.operations',compact('panel','days','rows','cards','pages','content','expenses'));
    }

    public function expense(Request $request, AuditService $audit)
    {
        $data=$request->validate([
            'reference'=>'required|uuid','void'=>'sometimes|boolean',
            'amount'=>'required_unless:void,1|numeric|decimal:0,2|min:0.01|max:100000000',
            'description'=>'required_unless:void,1|string|max:150',
            'spent_on'=>'required_unless:void,1|date_format:Y-m-d|before_or_equal:'.now('Asia/Kolkata')->toDateString(),
        ]);
        DB::transaction(function () use ($data,$audit,$request) {
            $actor=$request->user();
            if ($request->boolean('void')) {
                $entry=DB::table('operating_expenses')->where('reference',$data['reference'])->whereNull('voided_at')->lockForUpdate()->first();
                abort_unless($entry,404);
                DB::table('operating_expenses')->where('id',$entry->id)->update(['voided_at'=>now()]);
                $audit->record('expense.voided','operating_expenses',$entry->id,(array)$entry,null,$actor);
                return;
            }
            $record=['reference'=>$data['reference'],'spent_on'=>$data['spent_on'],'description'=>$data['description'],
                'amount_minor'=>(int)round($data['amount']*100),'entered_by'=>$actor->id,'created_at'=>now()];
            if (DB::table('operating_expenses')->insertOrIgnore($record)) {
                $audit->record('expense.recorded','operating_expenses',null,null,$record,$actor);
            }
        });
        return back()->with('success','Expense records updated.');
    }

    public function save(Request $request, AuditService $audit)
    {
        $rules=['sections'=>'required|array:'.implode(',',array_keys(self::SECTIONS)), 'hidden'=>'sometimes|array:'.implode(',',array_keys(self::SECTIONS)), 'menu'=>'required|array:'.implode(',',array_keys(self::MENU)), 'quote'=>'nullable|string|max:350','attribution'=>'required_with:quote|nullable|string|max:75','notice'=>'nullable|string|max:160'];
        foreach (self::SECTIONS as $key=>$label) {
            $rules['sections.'.$key]='required|string|max:90';
            $rules['hidden.'.$key]='sometimes|boolean';
        }
        foreach (self::MENU as $key=>$label) $rules['menu.'.$key]='required|string|max:32';
        $data=$request->validate($rules);
        $before=SystemSetting::find('website.editor')?->value;
        SystemSetting::updateOrCreate(['key'=>'website.editor'],['value'=>$data,'is_public'=>false,'updated_by'=>$request->user()->id]);
        $audit->record('website.updated','system_settings',null,$before,$data,$request->user());
        return back()->with('success','Website updated.');
    }
}
