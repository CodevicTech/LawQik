@if($profileId ?? null)
    <a href="{{ route('admin.lawyers.show', $profileId) }}">{{ $personName }}</a>
@elseif($clientId ?? null)
    <a href="{{ route('admin.customers.show', $clientId) }}">{{ $personName }}</a>
@else
    {{ $personName }}
@endif
