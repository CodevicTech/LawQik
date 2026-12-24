<div class="admin-card mb-3">
    <div class="admin-card-header"><h5>{{ $title }}</h5></div>
    <div class="table-responsive">
        <table class="admin-table">
            <thead><tr>@foreach ($headers as $heading)<th scope="col">{{ $heading }}</th>@endforeach</tr></thead>
            <tbody>
                @forelse ($rows as [$url, $cells])
                    <tr>
                        @foreach ($cells as $cell)
                            <td class="text-break">
                                @if ($loop->first && $url)<a href="{{ $url }}">{{ $cell }}</a>
                                @elseif(is_array($cell))<a href="{{ $cell[0] }}">{{ $cell[1] }}</a>
                                @else{{ $cell }}@endif
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ count($headers) }}" class="admin-empty">No records found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @isset($page)
        @include('admin.partials.pagination', ['paginator' => $page])
    @endisset
</div>
