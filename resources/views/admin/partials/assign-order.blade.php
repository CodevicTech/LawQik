@if(auth()->user()->hasRole('admin'))
<section id="assign-order">
    <h2 class="h5">{{ data_get($consultation->price_snapshot,'rules.custom_service.title') ?? data_get($consultation->price_snapshot,'rules.document_review.type') ?? 'Service order' }}</h2>
    @if(data_get($consultation->metadata,'business_callback_pending'))
        <p class="alert alert-warning">Business callback pending. Assigning now hands follow-up to the selected lawyer.</p>
    @endif
    @foreach($consultation->orderAnswers() as $answer)
        <div class="small mb-2 text-break"><strong>{{ $answer['label'] }}</strong><br>{{ $answer['value'] }}</div>
    @endforeach
    @if(in_array($consultation->status,['awaiting_assignment','offer_sent','waiting_customer_decision','accepted','active']) && $consultation->payments->whereIn('status',['captured','partially_refunded'])->isNotEmpty())
        <form method="post" action="{{ route('admin.consultations.reassign',$consultation) }}">
            @csrf
            <input type="hidden" name="previous_lawyer_id" value="{{ $consultation->lawyer_profile_id ?? 0 }}">
            <label class="form-label fw-bold" for="order-lawyer">{{ $consultation->lawyer_profile_id ? 'Replace lawyer' : 'Assign lawyer' }}</label>
            <input class="form-control mb-2" type="search" aria-label="Filter lawyers" placeholder="Name, practice or bar number" oninput="for(const option of this.form.elements.lawyer_profile_id.options) option.hidden=!!option.value && !option.text.toLowerCase().includes(this.value.toLowerCase())">
            <select id="order-lawyer" name="lawyer_profile_id" class="form-select mb-2" required size="6">
                @foreach($lawyers as $candidate)
                    @php($available = $candidate->verification_status === 'approved' && $candidate->is_active && $candidate->user?->status === 'active' && $candidate->user_id !== $consultation->customer_id)
                    <option value="{{ $candidate->id }}" @disabled(!$available || $candidate->id === $consultation->lawyer_profile_id)>
                        {{ $candidate->display_name }} · {{ $candidate->bar_registration_number ?: $candidate->user?->email }} · {{ $candidate->expertise->pluck('subcategory.name')->filter()->join(', ') }}
                        {{ !$available ? ' (inactive or unverified)' : ($candidate->id === $consultation->lawyer_profile_id ? ' (current)' : '') }}
                    </option>
                @endforeach
            </select>
            <p class="small text-muted">Only active, verified lawyers can be assigned. The selected lawyer gets access to the order, documents and conversation history.</p>
            <button class="btn btn-gold" data-confirm="Assign this lawyer and notify both parties?">Assign and notify</button>
        </form>
    @else
        <p>Assignment requires an open, paid order.</p>
    @endif
</section>
@endif
