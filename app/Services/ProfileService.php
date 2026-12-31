<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Attachment;
use App\Models\CustomerProfile;
use App\Models\LawyerExpertise;
use App\Models\LawyerLanguage;
use App\Models\LawyerProfile;
use App\Models\LawyerServiceArea;
use App\Models\LawyerVerificationDocument;
use App\Models\User;
use App\Support\PracticeCourts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProfileService
{
    public function updateCustomer(User $user, array $data): CustomerProfile
    {
        $profile = $user->customerProfile()->firstOrFail();
        $profile->update($data);

        return $profile->fresh();
    }

    public function ownLawyerProfile(User $user): LawyerProfile
    {
        $profile = $user->lawyerProfile()->firstOrFail();

        return $profile->load(['user.avatar', 'expertise', 'languages', 'serviceAreas', 'practiceState', 'practiceCity.district', 'courtDistrict.state', 'presence']);
    }

    public function updateLawyer(User $user, array $data): LawyerProfile
    {
        $profile = $user->lawyerProfile()->firstOrFail();

        return DB::transaction(function () use ($profile, $data, $user): LawyerProfile {
            $courts = $data['practice_courts'] ?? $profile->practice_courts ?? [];
            if (! in_array('high', $courts, true)) {
                $data['high_court'] = null;
            }
            $data = array_replace($data, PracticeCourts::attributes($data));

            $profile->update(array_intersect_key($data, array_flip([
                'display_name',
                'public_phone',
                'practice_courts',
                'high_court',
                'court_district_id',
                'bar_registration_number',
                'bar_council',
                'enrollment_year',
                'practice_state_id',
                'practice_city_id',
                'experience_years',
                'bio',
                'accepts_instant',
                'consultation_modes',
            ])));

            if (array_key_exists('expertise', $data)) {
                LawyerExpertise::query()->where('lawyer_profile_id', $profile->id)->delete();

                $primaryAssigned = false;
                foreach ($data['expertise'] as $item) {
                    $isPrimary = (bool) ($item['is_primary'] ?? false);
                    if ($primaryAssigned) {
                        $isPrimary = false;
                    }
                    $primaryAssigned = $primaryAssigned || $isPrimary;

                    LawyerExpertise::query()->create([
                        'lawyer_profile_id' => $profile->id,
                        'subcategory_id' => $item['subcategory_id'],
                        'proficiency_level' => $item['proficiency_level'] ?? 'intermediate',
                        'experience_years' => $item['experience_years'] ?? 0,
                        'is_primary' => $isPrimary,
                        'is_active' => true,
                    ]);
                }
            }

            if (array_key_exists('languages', $data)) {
                LawyerLanguage::query()->where('lawyer_profile_id', $profile->id)->delete();
                foreach ($data['languages'] as $code) {
                    LawyerLanguage::query()->create([
                        'lawyer_profile_id' => $profile->id,
                        'language_code' => $code,
                        'proficiency' => 'fluent',
                    ]);
                }
            }

            if (array_key_exists('service_areas', $data)) {
                LawyerServiceArea::query()->where('lawyer_profile_id', $profile->id)->delete();
                $primaryAssigned = false;
                foreach ($data['service_areas'] as $item) {
                    $isPrimary = (bool) ($item['is_primary'] ?? false);
                    if ($primaryAssigned) {
                        $isPrimary = false;
                    }
                    $primaryAssigned = $primaryAssigned || $isPrimary;

                    LawyerServiceArea::query()->create([
                        'lawyer_profile_id' => $profile->id,
                        'state_id' => $item['state_id'],
                        'district_id' => $item['district_id'] ?? null,
                        'city_id' => $item['city_id'] ?? null,
                        'is_primary' => $isPrimary,
                    ]);
                }
            }

            app(LawyerPhoto::class)->replace($user, $data['photo'] ?? null);

            return $this->ownLawyerProfile($user);
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $documents
     */
    public function submitVerification(User $user, array $documents): LawyerProfile
    {
        $profile = $user->lawyerProfile()->firstOrFail();

        return DB::transaction(function () use ($user, $profile, $documents): LawyerProfile {
            foreach ($documents as $document) {
                $attachment = Attachment::query()->findOrFail($document['attachment_id']);

                if ($attachment->uploaded_by !== $user->id) {
                    throw ApiException::forbidden('You may only attach your own documents.');
                }

                LawyerVerificationDocument::query()->updateOrCreate(
                    [
                        'lawyer_profile_id' => $profile->id,
                        'attachment_id' => $attachment->id,
                        'document_type' => $document['document_type'],
                    ],
                    [
                        'document_number_enc' => $document['document_number'] ?? null,
                        'status' => 'pending',
                    ],
                );
            }

            $profile->update(['verification_status' => 'submitted']);

            return $profile->fresh()->load('verificationDocuments.attachment');
        });
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function publicLawyers(array $filters = [])
    {
        return LawyerProfile::query()
            ->with(['user.avatar', 'expertise.subcategory', 'languages', 'practiceState', 'practiceCity.district', 'courtDistrict.state', 'presence'])
            ->withCount('publishedReviews as reviews_count')
            ->where('verification_status', 'approved')
            ->where('is_active', true)
            ->whereHas('user', fn ($user) => $user->where('status', 'active')->where(fn ($q) => $q->whereNull('email')->orWhere('email', 'not like', '%@lawqik-demo.example')))
            ->when(data_get($filters, 'court'), fn ($query, $court) => $query->whereJsonContains('practice_courts', $court))
            ->when(data_get($filters, 'high_court'), fn ($query, $name) => $query->where('high_court', $name))
            ->when(data_get($filters, 'subcategory_id'), fn ($query, $id) => $query->whereHas('expertise', fn ($q) => $q->where('subcategory_id', $id)->where('is_active', true)))
            ->when(data_get($filters, 'category_id'), fn ($query, $id) => $query->whereHas('expertise.subcategory', fn ($q) => $q->where('category_id', $id)))
            ->when(data_get($filters, 'state_id'), fn ($query, $id) => data_get($filters, 'court') === 'district'
                ? $query->whereHas('courtDistrict', fn ($district) => $district->where('state_id', $id))
                : $query->where('practice_state_id', $id))
            ->when(data_get($filters, 'district_id'), fn ($query, $id) => data_get($filters, 'court') === 'district'
                ? $query->where('court_district_id', $id)
                : $query->where(fn ($q) => $q->where('court_district_id', $id)->orWhere(fn ($q) => $q->whereNull('court_district_id')->whereHas('practiceCity', fn ($city) => $city->where('district_id', $id)))))
            ->when(data_get($filters, 'city_id'), fn ($query, $id) => $query->where('practice_city_id', $id))
            ->when(data_get($filters, 'min_experience_years'), fn ($query, $years) => $query->where('experience_years', '>=', $years))
            ->when(data_get($filters, 'max_experience_years'), fn ($query, $years) => $query->where('experience_years', '<=', $years))
            ->when(data_get($filters, 'min_rating'), fn ($query, $rating) => $query->where('average_rating', '>=', $rating))
            ->when(data_get($filters, 'language_code'), fn ($query, $code) => $query->whereHas('languages', fn ($q) => $q->where('language_code', $code)))
            ->when(data_get($filters, 'online_only'), fn ($query, $online) => $online
                    ? $query->whereHas('presence', fn ($q) => $q
                        ->where('status', 'online')
                        ->where('last_seen_at', '>=', now()->subSeconds((int) config('consultation.presence_ttl_seconds', 90))))
                    : $query)
            ->when(data_get($filters, 'search'), fn ($query, $search) => $query->where('display_name', 'ilike', "%{$search}%"))
            ->when(data_get($filters, 'directory_term'), function ($query, string $term): void {
                $pattern = '%'.addcslashes($term, '\\%_').'%';

                $query->where(function ($query) use ($pattern): void {
                    $query->where('display_name', 'ilike', $pattern)
                        ->orWhereHas('practiceCity', fn ($city) => $city->where('name', 'ilike', $pattern))
                        ->orWhereHas('practiceState', fn ($state) => $state->where('name', 'ilike', $pattern))
                        ->orWhereHas('expertise', fn ($expertise) => $expertise
                            ->where('is_active', true)
                            ->whereHas('subcategory', fn ($subcategory) => $subcategory
                                ->where('name', 'ilike', $pattern)
                                ->orWhereHas('category', fn ($category) => $category->where('name', 'ilike', $pattern))));
                });
            })
            ->when(data_get($filters, 'consultation_mode'), fn ($query, $mode) => $query
                ->where(fn ($query) => $query->whereNull('consultation_modes')->orWhereJsonContains('consultation_modes', $mode)))
            ->when(data_get($filters, 'prioritize_online'), fn ($query) => $query
                ->withExists(['presence as is_live' => fn ($presence) => $presence
                    ->where('status', 'online')
                    ->where('last_seen_at', '>=', now()->subSeconds((int) config('consultation.presence_ttl_seconds', 90)))])
                ->orderByDesc('is_live'))
            ->when(
                data_get($filters, 'sort') === 'experience',
                fn ($query) => $query->orderByDesc('experience_years'),
                fn ($query) => $query->orderByDesc('average_rating')->orderBy('id'),
            )
            ->paginate((int) data_get($filters, 'per_page', config('api.pagination.default_per_page', 20)),
                page: data_get($filters, 'prioritize_online') ? 1 : null);
    }

    public function slug(string $displayName): string
    {
        return Str::slug($displayName).'-'.Str::lower(Str::random(6));
    }
}
