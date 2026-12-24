<section id="orders" class="mb-4">
    <h2 class="h4">All orders</h2>
    @include('admin.lawyers.history-table', [
        'title' => 'Consultations and service orders', 'headers' => ['Reference', 'Service', 'Assigned advocate', 'Status', 'Created'],
        'rows' => $orders->map(fn ($row) => [
            $row->kind === 'consultation' ? route('admin.consultations.show', $row->public_id) : ($admin ? route('admin.orders.service', $row->public_id) : null),
            [$row->public_id, $row->kind === 'consultation' ? $row->service : $label($row->service), $row->advocate_id ? [route('admin.lawyers.show', $row->advocate_id), $row->advocate] : '—', $label($row->status), $ist($row->created_at)],
        ]),
        'page' => $orders,
    ])
</section>

<section id="consultations" class="mb-4">
    <h2 class="h4">Paid consultations</h2>
    @if ($admin)<p class="text-muted">Open a consultation to see its saved conversation, including messages sent from the apps.</p>@endif
    @include('admin.lawyers.history-table', [
        'title' => 'Paid consultation history', 'headers' => ['Reference', 'Type', 'Advocate', 'Status', 'Created'],
        'rows' => $paidConsultations->map(fn ($row) => [
            route('admin.consultations.show', $row).($admin ? '#chat-history' : ''),
            [$row->public_id, $row->consultationType?->name ?? 'Consultation', $row->lawyerProfile ? [route('admin.lawyers.show', $row->lawyerProfile), $row->lawyerProfile->display_name] : 'Unassigned', $label($row->status), $ist($row->created_at)],
        ]),
        'page' => $paidConsultations,
    ])
</section>

<section id="payments" class="mb-4">
    <h2 class="h4">Payments</h2>
    @include('admin.lawyers.history-table', [
        'title' => 'Payment history', 'headers' => ['Reference', 'Status', 'Amount', 'Created', 'Captured'],
        'rows' => $payments->map(fn ($row) => [
            route('admin.payments.show', $row),
            [$row->public_id, $label($row->status), ($row->currency === 'INR' ? '₹' : $row->currency.' ').number_format($row->total_minor / 100, 2), $ist($row->created_at), $ist($row->captured_at)],
        ]),
        'page' => $payments,
    ])
</section>

@if ($questions !== null)
    <section id="questions" class="mb-4">
        <h2 class="h4">Free questions</h2>
        <p class="text-muted">Open a question to read the answers and view each responding lawyer’s profile.</p>
        @include('admin.lawyers.history-table', [
            'title' => 'Questions asked by this customer', 'headers' => ['Question', 'Category', 'Visibility', 'Answers', 'Posted'],
            'rows' => $questions->map(fn ($row) => [
                route('admin.free-questions.show', $row->id),
                [$row->title, $row->category ?: 'General', $row->hidden_at ? 'Hidden' : 'Public', $row->answer_count, $ist($row->created_at)],
            ]),
            'page' => $questions,
        ])
    </section>
@endif
