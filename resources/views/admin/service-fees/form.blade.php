@extends('layouts.admin')

@section('title', ($fee ? 'Edit' : 'Add').' service fee')

@section('content')
    @php($newDraft = $fee === null && request()->boolean('drafting'))
    <div class="mb-4">
        <h1 class="page-title h3 mb-1">{{ $newDraft ? 'Add drafting option' : ($fee ? 'Edit service fee' : 'Add service fee') }}</h1>
        <p class="page-subtitle mb-0">Prices are server-side only; customers never submit amounts.</p>
    </div>

    <div class="admin-card p-4">
        <form method="POST" action="{{ $fee ? route('admin.service-fees.update', $fee) : route('admin.service-fees.store') }}">
            @csrf
            @if ($fee)
                @method('PUT')
            @endif

            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="service_type">Service type</label>
                    <select class="form-select" id="service_type" name="service_type" required>
                        @foreach (['written_advice', 'custom_service'] as $option)
                            <option value="{{ $option }}" @selected(old('service_type', $fee?->service_type ?? ($newDraft ? 'custom_service' : null)) === $option)>{{ str_replace('_', ' ', ucfirst($option)) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="title">Title</label>
                    <input class="form-control" id="title" name="title" value="{{ old('title', $fee?->title) }}" required>
                </div>

                <div class="col-md-6">
                    <label class="form-label" for="category_id">Category (optional)</label>
                    <select class="form-select" id="category_id" name="category_id">
                        <option value="">Global / all categories</option>
                        @foreach ($categories as $id => $name)
                            <option value="{{ $id }}" @selected((string) old('category_id', $fee?->category_id) === (string) $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="subcategory_id">Subcategory (optional)</label>
                    <select class="form-select" id="subcategory_id" name="subcategory_id">
                        <option value="">Category / global scope</option>
                        @foreach ($subcategories as $id => $name)
                            <option value="{{ $id }}" @selected((string) old('subcategory_id', $fee?->subcategory_id) === (string) $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12">
                    <label class="form-label" for="description">Description</label>
                    <textarea class="form-control" id="description" name="description" rows="3">{{ old('description', $fee?->description) }}</textarea>
                </div>

                <div class="col-md-4">
                    <label class="form-label" for="amount_minor">Base price (₹ minor)</label>
                    <input class="form-control" type="number" min="0" step="1" id="amount_minor" name="amount_minor" value="{{ old('amount_minor', $fee?->amount_minor) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="tax_minor">Tax (₹ minor)</label>
                    <input class="form-control" type="number" min="0" step="1" id="tax_minor" name="tax_minor" value="{{ old('tax_minor', $fee?->tax_minor ?? 0) }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="currency">Currency</label>
                    <input class="form-control" id="currency" name="currency" value="{{ old('currency', $fee?->currency ?? 'INR') }}" maxlength="3" required>
                </div>

                <div class="col-md-4">
                    <label class="form-label" for="platform_commission_minor">Platform commission (₹ minor)</label>
                    <input class="form-control" type="number" min="0" step="1" id="platform_commission_minor" name="platform_commission_minor" value="{{ old('platform_commission_minor', $fee?->platform_commission_minor ?? 0) }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="lawyer_payout_minor">Lawyer payout (₹ minor)</label>
                    <input class="form-control" type="number" min="0" step="1" id="lawyer_payout_minor" name="lawyer_payout_minor" value="{{ old('lawyer_payout_minor', $fee?->lawyer_payout_minor ?? 0) }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="followup_limit">Follow-up limit</label>
                    <select class="form-select" id="followup_limit" name="followup_limit" required>
                        @foreach ([2, 3] as $option)
                            <option value="{{ $option }}" @selected((int) old('followup_limit', $fee?->followup_limit ?? 2) === $option)>{{ $option }} follow-ups</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label" for="response_deadline_hours">Response deadline (hours)</label>
                    <input class="form-control" type="number" min="1" max="720" id="response_deadline_hours" name="response_deadline_hours" value="{{ old('response_deadline_hours', $fee?->response_deadline_hours ?? 24) }}" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="delivery_deadline_hours">Delivery deadline (hours)</label>
                    <input class="form-control" type="number" min="1" max="720" id="delivery_deadline_hours" name="delivery_deadline_hours" value="{{ old('delivery_deadline_hours', $fee?->delivery_deadline_hours ?? 72) }}" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="sort_order">Sort order</label>
                    <input class="form-control" type="number" min="0" id="sort_order" name="sort_order" value="{{ old('sort_order', $fee?->sort_order ?? 0) }}">
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" @checked((bool) old('is_active', $fee?->is_active ?? true))>
                        <label class="form-check-label" for="is_active">Active</label>
                    </div>
                </div>

                <div class="col-md-6">
                    <label class="form-label" for="effective_from">Effective from (IST)</label>
                    <input class="form-control" aria-label="{{ str_replace('_', ' ', $field ?? 'Effective time') }} (IST)" type="datetime-local" id="effective_from" name="effective_from" value="{{ old('effective_from', $fee?->effective_from?->copy()->setTimezone('Asia/Kolkata')->format('Y-m-d\TH:i')) }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="effective_to">Effective to (IST)</label>
                    <input class="form-control" aria-label="{{ str_replace('_', ' ', $field ?? 'Effective time') }} (IST)" type="datetime-local" id="effective_to" name="effective_to" value="{{ old('effective_to', $fee?->effective_to?->copy()->setTimezone('Asia/Kolkata')->format('Y-m-d\TH:i')) }}">
                </div>
            </div>

            <fieldset class="mt-4" id="custom-service-fields" hidden disabled>
                <legend class="h5">Client request form</legend>
                <p>Choose a subcategory to route requests to lawyers with that expertise. Clients book this service as a chat consultation.</p>
                <label class="form-label" for="featured_business">Client Home section</label>
                <select class="form-select mb-3" name="featured_business" id="featured_business">
                    <option value="0">Legal services · Explore Our Services</option>
                    <option value="1" @selected(old('featured_business', data_get($fee?->metadata, 'featured_business', false)))>Business services · Carousel</option>
                </select>
                <p class="form-text">Business services automatically ask for the contact person’s name, WhatsApp number, preferred callback date and time, company name, state, business type and business description. Use the fields below for additional questions.</p>
                <input type="hidden" name="document_drafting" value="0">
                <label class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" name="document_drafting" value="1" @checked(old('document_drafting', data_get($fee?->metadata, 'document_drafting', $newDraft)))>
                    Show under Document Drafting
                </label>
                <label class="form-label" for="lawyer_percentage">Drafting lawyer share (%)</label>
                <input class="form-control mb-3" type="number" min="0" max="100" step=".01" id="lawyer_percentage" name="lawyer_percentage" value="{{ old('lawyer_percentage', data_get($fee?->metadata, 'lawyer_percentage', 80)) }}">
                <p class="form-text">Drafting uses the fixed base price above. The lawyer share applies before tax. Clients provide their drafting instructions.</p>
                <label class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" name="allow_upload" value="1" @checked(old('allow_upload', $errors->any() ? false : data_get($fee?->metadata, 'allow_upload', $newDraft)))>
                    Allow document uploads
                </label>
                <div id="service-fields">
                    @foreach (array_values(old('fields', $errors->any() ? [] : data_get($fee?->metadata, 'fields', []))) as $index => $field)
                        @include('admin.service-fees.field')
                    @endforeach
                </div>
                <template id="service-field-template">
                    @include('admin.service-fees.field', ['index' => 'NEW', 'field' => []])
                </template>
                <button class="btn btn-outline-navy" id="add-service-field" type="button">Add field</button>
            </fieldset>
            <script data-admin-page>
                (() => {
                    const type = document.getElementById('service_type');
                    const section = document.getElementById('custom-service-fields');
                    const fields = document.getElementById('service-fields');
                    let next = fields.childElementCount;
                    function update() {
                        const custom = type.value === 'custom_service';
                        section.disabled = section.hidden = !custom;
                        for (const name of ['lawyer_payout_minor', 'followup_limit', 'response_deadline_hours', 'delivery_deadline_hours']) {
                            const input = document.getElementById(name);
                            input.disabled = input.parentElement.hidden = custom;
                        }
                    }
                    update();
                    type.addEventListener('change', update);
                    document.getElementById('add-service-field').addEventListener('click', () => {
                        const row = document.getElementById('service-field-template').content.cloneNode(true);
                        row.querySelectorAll('[name]').forEach(input => {
                            input.name = input.name.replace('[NEW]', '[' + next + ']');
                        });
                        next++;
                        fields.append(row);
                        fields.lastElementChild.querySelector('input').focus();
                    });
                    fields.addEventListener('click', event => {
                        if (event.target.matches('[data-remove-field]')) event.target.closest('.row').remove();
                    });
                })();
            </script>
            <div class="d-flex gap-2 mt-4">
                <button class="btn btn-gold" type="submit">{{ $fee ? 'Save changes' : 'Create fee' }}</button>
                <a href="{{ route('admin.service-fees.index') }}" class="btn btn-outline-navy">Cancel</a>
            </div>
        </form>
    </div>
@endsection
