<div class="row g-2 mb-3 align-items-end">
    <label class="col-md">Field label
        <input class="form-control" name="fields[{{ $index }}][label]" maxlength="120" required value="{{ $field['label'] ?? '' }}">
    </label>
    <label class="col-md">Field type
        <select class="form-select" name="fields[{{ $index }}][kind]">
            <option value="text">Text box</option>
            <option value="description" @selected(($field['kind'] ?? '') === 'description')>Description box</option>
        </select>
    </label>
    <label class="col-md">Default text
        <input class="form-control" name="fields[{{ $index }}][default]" maxlength="500" value="{{ $field['default'] ?? '' }}">
    </label>
    <label class="col-md-auto">
        <input type="checkbox" name="fields[{{ $index }}][required]" value="1" @checked($field['required'] ?? false)>
        Required
    </label>
    <div class="col-md-auto"><button class="btn btn-outline-danger" type="button" data-remove-field>Remove</button></div>
</div>
