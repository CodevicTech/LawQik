<div class="row g-2 mb-3 align-items-end">
    <label class="col-md-5">Document type
        <input class="form-control" name="types[{{ $index }}][name]" maxlength="120" required value="{{ $row['name'] ?? '' }}">
    </label>
    <label class="col-md-5">Lawyer expertise
        <select class="form-select" name="types[{{ $index }}][subcategory_id]" required>
            <option value="">Select expertise</option>
            @foreach ($expertise as $area)
                <option value="{{ $area->id }}" @selected(($row['subcategory_id'] ?? null) == $area->id)>{{ $area->name }}</option>
            @endforeach
        </select>
    </label>
    <div class="col-md-2">
        <button class="btn btn-outline-danger" type="button" data-remove-type>Remove</button>
    </div>
</div>
