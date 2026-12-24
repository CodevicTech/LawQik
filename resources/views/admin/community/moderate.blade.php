<form method="post" action="{{ route('admin.free-questions.moderate', $question->id) }}" class="d-flex align-items-center flex-wrap gap-2 my-3">
    @csrf
    <input type="hidden" name="answer" value="{{ $answerId }}">
    @if($reports->has($answerId))
        <strong class="badge bg-danger">{{ $reports[$answerId]->count() }} reports · {{ $reports[$answerId]->pluck('reason')->unique()->join(', ') }}</strong>
        <button class="btn btn-sm btn-outline-secondary" name="action" value="dismiss">Dismiss reports</button>
    @endif
    @if($target->hidden_at)
        <span class="text-danger">Removed</span>
        <button class="btn btn-sm btn-outline-primary" name="action" value="restore">Restore</button>
    @else
        <button class="btn btn-sm btn-outline-danger" name="action" value="remove" onclick="return confirm('Remove this from public view?')">Remove {{ $answerId ? 'answer' : 'question' }}</button>
    @endif
</form>
