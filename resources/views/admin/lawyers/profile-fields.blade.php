<div class="col-12">
    @isset($lawyer)
        @include('admin.partials.profile-avatar', ['account'=>$lawyer->user, 'name'=>$lawyer->display_name])
    @endisset
    <label for="photo" class="form-label">Public profile photo</label>
    <input class="form-control" type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp">
    <small class="text-muted">JPG, PNG or WebP up to 5 MB. Leave blank to keep the current photo.</small>
    @error('photo')<div class="text-danger">{{ $message }}</div>@enderror
</div>
<fieldset class="col-12">
    <legend class="form-label fs-6">Areas of expertise</legend>
    <input type="hidden" name="expertise_present" value="1">
    @php($selectedAreas = old('expertise_present') ? old('expertise_ids', []) : (isset($lawyer) ? $lawyer->expertise->where('is_active', true)->pluck('subcategory_id')->all() : []))
    <div class="row g-2 overflow-auto border rounded p-2 mx-0" style="max-height: 14rem">
        @foreach ($expertise as $item)
            <label class="col-md-6"><input type="checkbox" class="form-check-input me-1" name="expertise_ids[]" value="{{ $item->id }}" @checked(in_array($item->id,(array)$selectedAreas))> {{ $item->name }}</label>
        @endforeach
    </div>
</fieldset>
<div class="col-12">@include('practice-fields')</div>
