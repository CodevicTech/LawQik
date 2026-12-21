<form class="admin-card p-3 mt-3" method="POST" action="{{ route('admin.orders.service.cancel', $order) }}">
    @csrf
    <h2 class="h6">Cancel order</h2>
    <label class="form-label" for="order-cancel-reason">Reason</label>
    <textarea class="form-control mb-2" id="order-cancel-reason" name="reason" maxlength="500" required>{{ old('reason') }}</textarea>
    @error('reason') <p class="text-danger">{{ $message }}</p> @enderror
    <button class="btn btn-outline-danger" data-confirm="Cancel this order?">Cancel order</button>
</form>
