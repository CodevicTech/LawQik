@php($photo = $account?->avatar)
@php($signedPhoto = $photo?->purpose === 'client_profile_photo' && $photo->uploaded_by === $account->id)
@if ($photo && (!$photo->is_private || $signedPhoto))
    <img src="{{ $signedPhoto ? \Illuminate\Support\Facades\URL::temporarySignedRoute('profile.photo', now()->addMinutes(15), ['attachment'=>$photo]) : url('/'.$photo->disk_path) }}" alt="Profile photo of {{ $name }}"
         width="64" height="64" class="rounded-circle border flex-shrink-0" style="object-fit: cover">
@else
    <span class="d-inline-flex align-items-center justify-content-center rounded-circle border bg-light fw-bold flex-shrink-0"
          style="width:64px;height:64px" aria-hidden="true">{{ mb_strtoupper(mb_substr($name, 0, 1)) }}</span>
@endif
