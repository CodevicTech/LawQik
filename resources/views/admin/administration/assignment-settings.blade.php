@extends('layouts.admin')

@section('title', 'Assignment settings')

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3 mb-1">Assignment settings</h1>
        <p class="page-subtitle mb-0">Control timeouts, retries, prioritisation and manual assignment for instant consultations.</p>
    </div>

    <form method="POST" action="{{ route('admin.settings.assignment.update') }}">
        @csrf
        @method('PUT')

        <div class="row g-3">
            <div class="col-lg-6">
                <div class="admin-card p-4 h-100">
                    <h5 class="mb-3">Timeouts and retries</h5>

                    <div class="mb-3">
                        <label class="form-label" for="lawyer_response_timeout_seconds">Lawyer response timeout (seconds)</label>
                        <input class="form-control" id="lawyer_response_timeout_seconds" name="lawyer_response_timeout_seconds" type="number" min="5" max="600" value="{{ old('lawyer_response_timeout_seconds', $values['lawyer_response_timeout_seconds']) }}" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="customer_wait_timeout_seconds">Customer wait decision timeout (seconds)</label>
                        <input class="form-control" id="customer_wait_timeout_seconds" name="customer_wait_timeout_seconds" type="number" min="5" max="600" value="{{ old('customer_wait_timeout_seconds', $values['customer_wait_timeout_seconds']) }}" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="max_attempts">Maximum assignment attempts</label>
                        <input class="form-control" id="max_attempts" name="max_attempts" type="number" min="1" max="50" value="{{ old('max_attempts', $values['max_attempts']) }}" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="priority">Assignment priority</label>
                        <input class="form-control" id="priority" name="priority" type="number" min="0" max="100" value="{{ old('priority', $values['priority']) }}" required>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="admin-card p-4 h-100">
                    <h5 class="mb-3">Assignment controls</h5>

                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="auto_reassign_enabled" id="auto_reassign_enabled" value="1" @checked(old('auto_reassign_enabled', $values['auto_reassign_enabled']))>
                        <label class="form-check-label" for="auto_reassign_enabled">Automatically try the next eligible lawyer</label>
                    </div>

                    <div class="form-check mb-4">
                        <input class="form-check-input" type="checkbox" name="manual_assignment_enabled" id="manual_assignment_enabled" value="1" @checked(old('manual_assignment_enabled', $values['manual_assignment_enabled']))>
                        <label class="form-check-label" for="manual_assignment_enabled">Allow manual assignment and reassignment by administrators</label>
                    </div>

                    <div class="mb-4">
                        <label class="form-label" for="refund_rules">Refund rules (JSON)</label>
                        <textarea class="form-control font-monospace" id="refund_rules" name="refund_rules" rows="9" required>{{ old('refund_rules', $values['refund_rules']) }}</textarea>
                    </div>

                    <button class="btn btn-gold">Save assignment settings</button>
                </div>
            </div>
        </div>
    </form>
@endsection
