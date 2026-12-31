@extends('layouts.admin')

@section('title', ($record ? 'Edit ' : 'Add ').$config['singular'])

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3 mb-1">{{ $record ? 'Edit' : 'Add' }} {{ $config['singular'] }}</h1>
        <p class="page-subtitle mb-0">{{ $config['title'] }}</p>
    </div>

    <div class="admin-card p-4">
        <form method="POST" action="{{ $record ? route('admin.'.$config['route'].'.update', $record) : route('admin.'.$config['route'].'.store') }}">
            @csrf
            @if ($record)
                @method('PUT')
            @endif

            <div class="row g-3">
                @foreach ($config['fields'] as $field)
                    @php
                        $value = old($field, $config['resource'] === 'packages' && $field === 'description'
                            ? ($record?->metadata['description'] ?? '') : $record?->{$field});
                        if (in_array($field, ['effective_from', 'effective_to'], true) && $value instanceof \Carbon\CarbonInterface) {
                            $value = $value->copy()->setTimezone('Asia/Kolkata')->format('Y-m-d\TH:i');
                        }
                    @endphp

                    @if (in_array($field, $config['booleans'] ?? ['is_active'], true))
                        <div class="col-12">
                            <div class="form-check">
                                <input type="hidden" name="{{ $field }}" value="0">
                                <input class="form-check-input" type="checkbox" id="{{ $field }}" name="{{ $field }}" value="1" @checked((bool) ($value ?? ($field === 'is_active')))>
                                <label class="form-check-label" for="{{ $field }}">{{ str_replace('_', ' ', ucfirst($field)) }}</label>
                            </div>
                        </div>
                    @elseif ($field === 'followup_limit')
                        <div class="col-md-6">
                            <label for="followup_limit" class="form-label">Follow-up questions</label>
                            <select class="form-select" name="followup_limit" id="followup_limit">
                                <option value="">Default</option>
                                @foreach ([2, 3] as $limit)
                                    <option value="{{ $limit }}" @selected((int) $value === $limit)>{{ $limit }}</option>
                                @endforeach
                            </select>
                        </div>
                    @elseif ($field === 'price_minor')
                        <div class="col-md-6">
                            <label for="price_minor" class="form-label">Session price in paise</label>
                            <input id="price_minor" type="number" min="0" required class="form-control" name="price_minor" value="{{ $value }}">
                            <small class="text-muted">Enter 49900 for ₹499.</small>
                        </div>
                    @elseif ($field === 'description')
                        <div class="col-12">
                            <label class="form-label" for="description">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="3">{{ $value }}</textarea>
                        </div>
                    @elseif ($field === 'scope_type')
                        <div class="col-md-6">
                            <label class="form-label" for="scope_type">Scope type</label>
                            <select class="form-select" id="scope_type" name="scope_type" required>
                                @foreach (array_keys($options['scope']) as $scope)
                                    @if ($scope === 'global' || in_array($scope, ['category', 'subcategory', 'lawyer', 'state', 'consultation_type'], true))
                                        <option value="{{ $scope }}" @selected($value === $scope)>{{ str_replace('_', ' ', ucfirst($scope)) }}</option>
                                    @endif
                                @endforeach
                            </select>
                        </div>
                    @elseif ($field === 'scope_id')
                        <div class="col-md-6">
                            <label class="form-label" for="scope_id">Scope record</label>
                            <select class="form-select" id="scope_id" name="scope_id">
                                <option value="">Global / all</option>
                                @foreach ($options['scope'] as $scope => $recordsForScope)
                                    @if (is_iterable($recordsForScope))
                                        @foreach ($recordsForScope as $optionId => $optionLabel)
                                            <option value="{{ $optionId }}" data-scope="{{ $scope }}" @selected((string) $value === (string) $optionId)>{{ $optionLabel }} ({{ $scope }})</option>
                                        @endforeach
                                    @endif
                                @endforeach
                            </select>
                            <div class="form-text">Select a scope type first; matching records are shown automatically.</div>
                        </div>
                    @elseif ($field === 'code')
                        <div class="col-md-6">
                            <label class="form-label" for="code">Code</label>
                            <select class="form-select" id="code" name="code" required>
                                @foreach (['chat', 'voice', 'video'] as $option)
                                    <option value="{{ $option }}" @selected($value === $option)>{{ ucfirst($option) }}</option>
                                @endforeach
                            </select>
                        </div>
                    @elseif ($field === 'billing_mode')
                        <div class="col-md-6">
                            <label class="form-label" for="billing_mode">Billing mode</label>
                            <select class="form-select" id="billing_mode" name="billing_mode" required>
                                @foreach (['fixed_block'] as $option)
                                    <option value="{{ $option }}" @selected($value === $option)>{{ str_replace('_', ' ', ucfirst($option)) }}</option>
                                @endforeach
                            </select>
                        </div>
                    @elseif ($field === 'consultation_type_id')
                        <div class="col-md-6">
                            <label class="form-label" for="consultation_type_id">Consultation mode</label>
                            <select class="form-select" id="consultation_type_id" name="consultation_type_id" required>
                                <option value="">Choose…</option>
                                @foreach ($options['consultation_type'] as $optionId => $optionLabel)
                                    <option value="{{ $optionId }}" @selected((string) $value === (string) $optionId)>{{ $optionLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                    @elseif ($field === 'cancellation_policy_id')
                        <div class="col-md-6">
                            <label class="form-label" for="cancellation_policy_id">Cancellation policy</label>
                            <select class="form-select" id="cancellation_policy_id" name="cancellation_policy_id">
                                <option value="">Default policy</option>
                                @foreach ($options['cancellation_policy'] as $optionId => $optionLabel)
                                    <option value="{{ $optionId }}" @selected((string) $value === (string) $optionId)>{{ $optionLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                    @elseif ($field === 'duration_minutes')
                        <div class="col-md-6">
                            <label class="form-label" for="duration_minutes">Session minutes</label>
                            <select class="form-select" id="duration_minutes" name="duration_minutes" required>
                                @foreach ([15, 30, 45] as $option)
                                    <option value="{{ $option }}" @selected((int) $value === $option)>{{ $option }} minutes</option>
                                @endforeach
                            </select>
                        </div>
                    @elseif (in_array($field, ['effective_from', 'effective_to'], true))
                        <div class="col-md-6">
                            <label class="form-label" for="{{ $field }}">{{ str_replace('_', ' ', ucfirst($field)) }}</label>
                            <input class="form-control" aria-label="{{ str_replace('_', ' ', $field ?? 'Effective time') }} (IST)" type="datetime-local" id="{{ $field }}" name="{{ $field }}" value="{{ $value }}" @required($field === 'effective_from')>
                        </div>
                    @elseif ($config['resource'] === 'commission' && $field === 'rate_bps')
                        <div class="col-md-6">
                            <label class="form-label" for="share">Lawyer share (%) before fixed fees and caps</label>
                            <input id="share" class="form-control" type="number" name="lawyer_share" value="{{ old('lawyer_share',100 - ($value ?? 2000)/100) }}" min="0" max="100" step="0.01" required>
                            <small>Choose Lawyer and select a profile for direct bookings. Set fixed fee to 0 and leave cap blank for a percentage only.</small>
                        </div>
                    @elseif (in_array($field, ['amount_minor', 'fixed_minor', 'cap_minor', 'fee_minor', 'rate_bps', 'refund_rate_bps', 'duration_minutes', 'default_duration_minutes', 'initial_minutes', 'increment_minutes', 'grace_minutes', 'sort_order', 'hours_before'], true))
                        <div class="col-md-6">
                            <label class="form-label" for="{{ $field }}">{{ str_replace(['_minor', '_bps', '_'], [' (paise)', ' (basis points)', ' '], ucfirst($field)) }}</label>
                            <input class="form-control" type="number" min="0" step="1" id="{{ $field }}" name="{{ $field }}" value="{{ $value }}" @required(! in_array($field, ['followup_limit','cap_minor'], true))>
                        </div>
                    @else
                        <div class="col-md-6">
                            <label class="form-label" for="{{ $field }}">{{ str_replace('_', ' ', ucfirst($field)) }}</label>
                            <input class="form-control" id="{{ $field }}" name="{{ $field }}" value="{{ $value }}" required>
                        </div>
                    @endif
                @endforeach
            </div>

            <div class="d-flex gap-2 mt-4">
                <button class="btn btn-gold" type="submit">{{ $record ? 'Save changes' : 'Create rule' }}</button>
                <a href="{{ route('admin.'.$config['route'].'.index') }}" class="btn btn-outline-navy">Cancel</a>
            </div>
        </form>
    </div>
@endsection

@section('scripts')
    <script data-admin-page>
        const scopeType = document.getElementById('scope_type');
        const scopeId = document.getElementById('scope_id');

        function filterScopeOptions() {
            if (!scopeType || !scopeId) {
                return;
            }
            Array.from(scopeId.options).forEach((option) => {
                if (!option.dataset.scope) {
                    option.hidden = false;
                    return;
                }
                option.hidden = option.dataset.scope !== scopeType.value;
                if (option.hidden && option.selected) {
                    option.selected = false;
                    scopeId.value = '';
                }
            });
        }

        scopeType?.addEventListener('change', filterScopeOptions);
        filterScopeOptions();
    </script>
@endsection
