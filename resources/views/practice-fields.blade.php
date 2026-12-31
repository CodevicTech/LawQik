@php
    $districts = \App\Models\District::where('is_active',true)->orderBy('name')->get(['id','name','state_id']);
    $stateId = old('practice_state_id', $lawyer->practice_state_id ?? ($lawyer->courtDistrict->state_id ?? null));
    $districtId = old('court_district_id', $lawyer->court_district_id ?? null);
    $courts = (array) old('practice_courts', old('practice_present') ? [] : ($lawyer->practice_courts ?? []));
@endphp
<input type="hidden" name="practice_present" value="1">
<div class="row g-3">
    <label class="field col-md-6">Practice state
        <select class="form-select" name="practice_state_id" id="practice_state_id" @required(!isset($expertise))>
            <option value="">Choose state</option>
            @foreach (\App\Models\State::where('is_active',true)->orderBy('name')->get() as $state)
                <option value="{{ $state->id }}" @selected($stateId == $state->id)>{{ $state->name }}</option>
            @endforeach
        </select>
    </label>
    <label class="field col-md-6">District
        <select class="form-select" name="court_district_id" id="court_district_id" @required(!isset($expertise))>
            <option value="">Choose district</option>
            @foreach ($districts as $district)
                <option data-state="{{ $district->state_id }}" value="{{ $district->id }}" @selected($districtId == $district->id)>{{ $district->name }}</option>
            @endforeach
        </select>
    </label>
    <fieldset class="col-12">
        <legend class="fs-6">Practicing courts</legend>
        @foreach (['district'=>'District Court','high'=>'High Court','supreme'=>'Supreme Court of India'] as $id=>$name)
            <label class="me-3"><input type="checkbox" name="practice_courts[]" value="{{ $id }}" @checked(in_array($id,$courts))> {{ $name }}</label>
        @endforeach
    </fieldset>
    <label class="field col-12" id="high-choice">High Court
        <select class="form-select" name="high_court">
            <option value="">Choose High Court</option>
            @foreach (\App\Support\PracticeCourts::HIGH_COURTS as $court)
                <option @selected(old('high_court',$lawyer->high_court ?? '') === $court)>{{ $court }}</option>
            @endforeach
        </select>
    </label>
</div>
<script>
(() => {
    const state = document.getElementById('practice_state_id');
    const district = document.getElementById('court_district_id');
    const choices = Array.from(district.options).slice(1);
    function filter() {
        const previous = district.value;
        district.replaceChildren(district.options[0], ...choices.filter(o => o.dataset.state === state.value));
        district.value = previous;
        if (!district.value) district.selectedIndex = 0;
    }
    state.addEventListener('change', filter);
    filter();
    const high = document.querySelector('input[value="high"]');
    const choice = document.getElementById('high-choice');
    function toggle() {
        choice.style.display = high.checked ? '' : 'none';
        choice.querySelector('select').required = high.checked;
    }
    high.addEventListener('change', toggle);
    toggle();
})();
</script>
