@extends('layouts.admin')
@section('title', 'Service order')
@section('content')
    <a href="{{ route('admin.orders.index') }}">All orders</a>
    <h1 class="page-title h3 mt-3">{{ $order->public_id }}</h1>
    <p>@include('admin.partials.person', ['personName' => $order->customer?->name, 'clientId' => $order->customer?->public_id, 'profileId' => null]) · {{ str($order->service_type)->replace('_', ' ')->title() }} · {{ str($order->status)->replace('_', ' ')->title() }}</p>
    @if (!$order->isTerminal() && ($order->writtenAdviceOrder || $order->draftingOrder || $order->documentAnalysisOrder))
        @include('admin.finance.cancel-service-order', ['order' => $order])
    @endif
@endsection
