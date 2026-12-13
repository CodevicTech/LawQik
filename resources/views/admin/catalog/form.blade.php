@extends('layouts.admin')

@section('title', ($record ? 'Edit ' : 'Add ').$config['singular'])

@section('content')
    <div class="mb-4">
        <h1 class="page-title h3 mb-1">{{ $record ? 'Edit' : 'Add' }} {{ $config['singular'] }}</h1>
        <p class="page-subtitle mb-0">{{ $config['title'] }}</p>
    </div>

    <div class="admin-card p-4">
        <form method="POST" action="{{ $record ? route('admin.'.$config['resource'].'.update', $record) : route('admin.'.$config['resource'].'.store') }}">
            @csrf
            @if ($record)
                @method('PUT')
            @endif

            <div class="row g-3">
                @foreach ($config['fields'] as $field)
                    @php
                        $value = old($field, $record?->{$field});
                    @endphp
                    @if ($field === 'is_active')
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" @checked((bool) $value)>
                                <label class="form-check-label" for="is_active">Active</label>
                            </div>
                        </div>
                    @elseif ($field === 'description')
                        <div class="col-12">
                            <label class="form-label" for="description">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="4">{{ $value }}</textarea>
                        </div>
                    @elseif (str_ends_with($field, '_id') && isset($options[$field]))
                        <div class="col-md-6">
                            <label class="form-label" for="{{ $field }}">{{ str_replace('_', ' ', ucfirst(explode('_', $field)[0])) }}</label>
                            <select class="form-select" id="{{ $field }}" name="{{ $field }}" required>
                                <option value="">Choose…</option>
                                @foreach ($options[$field] as $optionId => $optionLabel)
                                    <option value="{{ $optionId }}" @selected((string) $value === (string) $optionId)>{{ $optionLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                    @elseif (in_array($field, ['sort_order', 'latitude', 'longitude'], true))
                        <div class="col-md-6">
                            <label class="form-label" for="{{ $field }}">{{ str_replace('_', ' ', ucfirst($field)) }}</label>
                            <input class="form-control" type="number" step="any" id="{{ $field }}" name="{{ $field }}" value="{{ $value }}">
                        </div>
                    @else
                        <div class="col-md-6">
                            <label class="form-label" for="{{ $field }}">{{ str_replace('_', ' ', ucfirst($field)) }}</label>
                            <input class="form-control" id="{{ $field }}" name="{{ $field }}" value="{{ $value }}" @required(in_array($field, ['name', 'code'], true))>
                        </div>
                    @endif
                @endforeach
            </div>

            <div class="d-flex gap-2 mt-4">
                <button class="btn btn-gold" type="submit">{{ $record ? 'Save changes' : 'Create '.$config['singular'] }}</button>
                <a href="{{ route('admin.'.$config['resource'].'.index') }}" class="btn btn-outline-navy">Cancel</a>
            </div>
        </form>
    </div>
@endsection
