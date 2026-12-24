<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Private payout details</title><body style="font:18px system-ui;max-width:35rem;margin:8vh auto;padding:1rem;color:#062748">
<h1>Beneficiary #{{ $row->id }}</h1><p>{{ $row->holder_name }}</p><p>{{ $row->bank_name }} {{ $row->ifsc }}</p>
<p>{{ $row->type==='upi'?'UPI ID':'Account number' }}</p><strong style="overflow-wrap:anywhere">{{ $value }}</strong>
<p>Close this tab after verification.</p></body></html>