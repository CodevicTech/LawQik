<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AiUsageLog;
use App\Models\Attachment;
use App\Models\City;
use App\Models\Consultation;
use App\Models\ConsultationMessage;
use App\Models\ConsultationReview;
use App\Models\ConsultationType;
use App\Models\CreditTransaction;
use App\Models\CustomerCreditAccount;
use App\Models\CustomerProfile;
use App\Models\Dispute;
use App\Models\DocumentAnalysisOrder;
use App\Models\DocumentAnalysisResult;
use App\Models\DraftingOrder;
use App\Models\DraftingVersion;
use App\Models\ExpertiseSubcategory;
use App\Models\HomepageBanner;
use App\Models\Invoice;
use App\Models\LawyerAvailability;
use App\Models\LawyerExpertise;
use App\Models\LawyerPresence;
use App\Models\LawyerPriceChangeRequest;
use App\Models\LawyerProfile;
use App\Models\LawyerServiceArea;
use App\Models\LawyerVerificationDocument;
use App\Models\LawyerWallet;
use App\Models\Notification;
use App\Models\Payment;
use App\Models\PayoutAccount;
use App\Models\PendingEarning;
use App\Models\PriceRule;
use App\Models\PromotionalOffer;
use App\Models\Refund;
use App\Models\Role;
use App\Models\ServiceFee;
use App\Models\ServiceOrder;
use App\Models\SystemSetting;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Models\WrittenAdviceMessage;
use App\Models\WrittenAdviceOrder;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Populates a local database with a realistic marketplace history so every
 * customer, lawyer and admin screen has something meaningful to show.
 *
 * The seeder is idempotent: demo records use fixed public identifiers and are
 * updated in place on subsequent runs. It never runs in production.
 */
class DemoDataSeeder extends Seeder
{
    private const PASSWORD = 'Demo123!';

    private const ADMIN_PASSWORD = 'TempAdmin123!';

    private const CUSTOMER_PASSWORD = 'Customer123!';

    private User $admin;

    /** @var array<string, User> */
    private array $customers = [];

    /** @var array<string, LawyerProfile> */
    private array $lawyers = [];

    /** @var array<string, ConsultationType> */
    private array $types = [];

    /** @var array<string, ExpertiseSubcategory> */
    private array $subcategories = [];

    public function run(): void
    {
        if (! app()->environment('local')) {
            $this->command?->warn('Demo data is only seeded in the local environment.');

            return;
        }

        DB::transaction(function (): void {
            $this->seedAdministrators();
            $this->seedCustomers();
            $this->seedLawyers();
            $this->seedBanners();
            $this->seedCoupons();
            $this->seedPricingFloor();
            $this->seedConsultations();
            $this->seedWrittenAdvice();
            $this->seedDocumentAnalysis();
            $this->seedDrafting();
            $this->seedAiConversations();
            $this->seedTickets();
            $this->seedNotifications();
            $this->seedLawyerFinance();
            $this->seedLawyerPriceRequests();
            $this->seedVerificationQueue();
        });

        $this->command?->info('Demo marketplace data seeded.');
        $this->command?->table(['Role', 'Email', 'Password'], [
            ['Admin', 'admin@example.test', self::ADMIN_PASSWORD],
            ['Staff', 'staff@demo.legaladvice.test', self::PASSWORD],
            ['Finance', 'finance@demo.legaladvice.test', self::PASSWORD],
            ['Customer', 'customer@example.test', self::CUSTOMER_PASSWORD],
            ['Customer', 'priya.sharma@demo.legaladvice.test', self::PASSWORD],
            ['Customer', 'rahul.verma@demo.legaladvice.test', self::PASSWORD],
            ['Lawyer', 'meera.iyer@demo.legaladvice.test', self::PASSWORD],
            ['Lawyer', 'arjun.nair@demo.legaladvice.test', self::PASSWORD],
            ['Lawyer', 'kavita.rao@demo.legaladvice.test', self::PASSWORD],
        ]);
    }

    private function seedAdministrators(): void
    {
        $this->admin = $this->ensureUser('admin@example.test', [
            'name' => 'Local Demo Admin',
            'account_type' => 'staff',
            'phone_e164' => '+919810000099',
            'preferred_language' => 'en',
            'timezone' => 'Asia/Kolkata',
            'status' => 'active',
        ], self::ADMIN_PASSWORD);
        $this->assignRole($this->admin, 'admin');

        $staff = $this->ensureUser('staff@demo.legaladvice.test', [
            'name' => 'Demo Operations Staff',
            'account_type' => 'staff',
            'phone_e164' => '+919810000098',
            'preferred_language' => 'en',
            'timezone' => 'Asia/Kolkata',
            'status' => 'active',
        ], self::PASSWORD);
        $this->assignRole($staff, 'staff');

        $finance = $this->ensureUser('finance@demo.legaladvice.test', [
            'name' => 'Demo Finance Officer',
            'account_type' => 'staff',
            'phone_e164' => '+919810000097',
            'preferred_language' => 'en',
            'timezone' => 'Asia/Kolkata',
            'status' => 'active',
        ], self::PASSWORD);
        $this->assignRole($finance, 'finance');
    }

    private function seedCustomers(): void
    {
        $primary = $this->ensureUser('customer@example.test', [
            'name' => 'Demo Customer',
            'account_type' => 'customer',
            'phone_e164' => '+919810000001',
            'preferred_language' => 'en',
            'timezone' => 'Asia/Kolkata',
            'status' => 'active',
        ], self::CUSTOMER_PASSWORD);
        $this->assignRole($primary, 'customer');

        $priya = $this->ensureUser('priya.sharma@demo.legaladvice.test', [
            'name' => 'Priya Sharma',
            'account_type' => 'customer',
            'phone_e164' => '+919810000002',
            'preferred_language' => 'hi',
            'timezone' => 'Asia/Kolkata',
            'status' => 'active',
        ], self::PASSWORD);
        $this->assignRole($priya, 'customer');

        $rahul = $this->ensureUser('rahul.verma@demo.legaladvice.test', [
            'name' => 'Rahul Verma',
            'account_type' => 'customer',
            'phone_e164' => '+919810000003',
            'preferred_language' => 'en',
            'timezone' => 'Asia/Kolkata',
            'status' => 'active',
        ], self::PASSWORD);
        $this->assignRole($rahul, 'customer');

        $this->customers = [
            'primary' => $primary,
            'priya' => $priya,
            'rahul' => $rahul,
        ];

        $mumbai = $this->city('Mumbai');
        $delhi = $this->city('New Delhi');

        CustomerProfile::query()->updateOrCreate(['user_id' => $primary->id], [
            'date_of_birth' => '1993-04-18',
            'gender' => 'female',
            'address' => '14 Marine Drive, Churchgate, Mumbai 400020',
            'preferred_state_id' => $mumbai->state_id,
            'preferred_city_id' => $mumbai->id,
        ]);

        CustomerProfile::query()->updateOrCreate(['user_id' => $priya->id], [
            'date_of_birth' => '1989-09-02',
            'gender' => 'female',
            'address' => '7 Bandra Hill Road, Bandra West, Mumbai 400050',
            'preferred_state_id' => $mumbai->state_id,
            'preferred_city_id' => $mumbai->id,
        ]);

        CustomerProfile::query()->updateOrCreate(['user_id' => $rahul->id], [
            'date_of_birth' => '1986-12-11',
            'gender' => 'male',
            'address' => 'B-42 Greater Kailash I, New Delhi 110048',
            'preferred_state_id' => $delhi->state_id,
            'preferred_city_id' => $delhi->id,
        ]);
    }

    private function seedLawyers(): void
    {
        $specs = [
            [
                'key' => 'meera',
                'name' => 'Adv. Meera Iyer',
                'email' => 'meera.iyer@demo.legaladvice.test',
                'phone' => '+919820000001',
                'city' => 'Mumbai',
                'bar' => 'MH/2012/04521',
                'council' => 'Bar Council of Maharashtra & Goa',
                'enrollment_year' => 2012,
                'experience_years' => 12,
                'bio' => 'Family law advocate handling divorce, custody, maintenance and mediation. Known for calm, practical advice and detailed written opinions.',
                'expertise' => [['Divorce', 12, true], ['Child Custody', 10, false], ['Maintenance', 11, false]],
                'rating' => 4.80,
                'total_consultations' => 214,
                'accepts_instant' => true,
                'presence' => 'online',
                'wallet' => [185000, 45000, 640000],
            ],
            [
                'key' => 'arjun',
                'name' => 'Adv. Arjun Nair',
                'email' => 'arjun.nair@demo.legaladvice.test',
                'phone' => '+919820000002',
                'city' => 'Bengaluru',
                'bar' => 'KA/2015/07834',
                'council' => 'Karnataka State Bar Council',
                'enrollment_year' => 2015,
                'experience_years' => 9,
                'bio' => 'Corporate and commercial litigator advising startups on contracts, shareholder disputes and employment exits.',
                'expertise' => [['Contract Dispute', 9, true], ['Shareholder Dispute', 7, false], ['Employment Contract', 8, false]],
                'rating' => 4.70,
                'total_consultations' => 158,
                'accepts_instant' => true,
                'presence' => 'away',
                'wallet' => [96000, 12000, 310000],
            ],
            [
                'key' => 'kavita',
                'name' => 'Adv. Kavita Rao',
                'email' => 'kavita.rao@demo.legaladvice.test',
                'phone' => '+919820000003',
                'city' => 'New Delhi',
                'bar' => 'DL/2007/01982',
                'council' => 'Bar Council of Delhi',
                'enrollment_year' => 2007,
                'experience_years' => 15,
                'bio' => 'Criminal defence counsel appearing before Delhi courts in bail, FIR quashing and cyber-crime matters.',
                'expertise' => [['Bail', 15, true], ['Criminal Defense', 15, false], ['Cyber Crime', 9, false]],
                'rating' => 4.90,
                'total_consultations' => 342,
                'accepts_instant' => true,
                'presence' => 'online',
                'wallet' => [270000, 60000, 1180000],
            ],
            [
                'key' => 'sameer',
                'name' => 'Adv. Sameer Khan',
                'email' => 'sameer.khan@demo.legaladvice.test',
                'phone' => '+919820000004',
                'city' => 'Pune',
                'bar' => 'MH/2018/09412',
                'council' => 'Bar Council of Maharashtra & Goa',
                'enrollment_year' => 2018,
                'experience_years' => 7,
                'bio' => 'Property and tenancy lawyer drafting sale deeds, lease agreements and handling RERA complaints.',
                'expertise' => [['Sale Deed', 7, true], ['Tenancy Dispute', 6, false], ['RERA', 5, false]],
                'rating' => 4.60,
                'total_consultations' => 91,
                'accepts_instant' => false,
                'presence' => 'offline',
                'wallet' => [42000, 8000, 130000],
            ],
            [
                'key' => 'ananya',
                'name' => 'Adv. Ananya Gupta',
                'email' => 'ananya.gupta@demo.legaladvice.test',
                'phone' => '+919820000005',
                'city' => 'Chennai',
                'bar' => 'TN/2014/05217',
                'council' => 'Bar Council of Tamil Nadu & Puducherry',
                'enrollment_year' => 2014,
                'experience_years' => 10,
                'bio' => 'Employment and tax lawyer helping employees and small businesses with termination, harassment and GST notices.',
                'expertise' => [['Employment Contract', 10, true], ['Termination', 9, false], ['GST', 8, false]],
                'rating' => 4.70,
                'total_consultations' => 176,
                'accepts_instant' => true,
                'presence' => 'online',
                'wallet' => [128000, 30000, 420000],
            ],
            [
                'key' => 'vikram',
                'name' => 'Adv. Vikram Singh',
                'email' => 'vikram.singh@demo.legaladvice.test',
                'phone' => '+919820000006',
                'city' => 'Lucknow',
                'bar' => 'UP/2019/08765',
                'council' => 'Bar Council of Uttar Pradesh',
                'enrollment_year' => 2019,
                'experience_years' => 6,
                'bio' => 'Civil and consumer law advocate. Verification documents are awaiting review by the operations team.',
                'expertise' => [['Consumer Complaint', 6, true], ['Civil Litigation', 5, false]],
                'rating' => 0.00,
                'total_consultations' => 0,
                'accepts_instant' => false,
                'presence' => 'offline',
                'wallet' => null,
                'verification_status' => 'under_review',
                'is_active' => false,
            ],
        ];

        foreach ($specs as $spec) {
            $user = $this->ensureUser($spec['email'], [
                'name' => $spec['name'],
                'account_type' => 'lawyer',
                'phone_e164' => $spec['phone'],
                'preferred_language' => 'en',
                'timezone' => 'Asia/Kolkata',
                'status' => 'active',
            ], self::PASSWORD);
            $this->assignRole($user, 'lawyer');

            $city = $this->city($spec['city']);

            $profile = LawyerProfile::query()->updateOrCreate(['user_id' => $user->id], [
                'display_name' => $spec['name'],
                'slug' => str_replace(['adv-', '.'], '', strtolower(str_replace(' ', '-', $spec['name']))),
                'bar_registration_number' => $spec['bar'],
                'bar_council' => $spec['council'],
                'enrollment_year' => $spec['enrollment_year'],
                'practice_state_id' => $city->state_id,
                'practice_city_id' => $city->id,
                'experience_years' => $spec['experience_years'],
                'bio' => $spec['bio'],
                'verification_status' => $spec['verification_status'] ?? 'approved',
                'is_active' => $spec['is_active'] ?? true,
                'accepts_instant' => $spec['accepts_instant'],
                'approved_at' => ($spec['is_active'] ?? true) ? now()->subMonths(8) : null,
            ]);

            // Rating and activity counters are not mass assignable, so write
            // them directly after the profile exists.
            DB::table('lawyer_profiles')->where('id', $profile->id)->update([
                'average_rating' => $spec['rating'],
                'total_consultations' => $spec['total_consultations'],
                'acceptance_rate' => 96.5,
                'avg_response_seconds' => 240,
            ]);

            $profile->refresh();

            $this->lawyers[$spec['key']] = $profile;

            LawyerExpertise::query()->where('lawyer_profile_id', $profile->id)->delete();
            foreach ($spec['expertise'] as [$subcategory, $years, $primary]) {
                LawyerExpertise::query()->create([
                    'lawyer_profile_id' => $profile->id,
                    'subcategory_id' => $this->subcategory($subcategory)->id,
                    'proficiency_level' => $primary ? 'expert' : 'advanced',
                    'experience_years' => $years,
                    'is_primary' => $primary,
                    'is_active' => true,
                ]);
            }

            DB::table('lawyer_languages')->where('lawyer_profile_id', $profile->id)->delete();
            foreach (['en', 'hi'] as $code) {
                DB::table('lawyer_languages')->insert([
                    'lawyer_profile_id' => $profile->id,
                    'language_code' => $code,
                    'proficiency' => 'fluent',
                ]);
            }

            LawyerServiceArea::query()->where('lawyer_profile_id', $profile->id)->delete();
            LawyerServiceArea::query()->create([
                'lawyer_profile_id' => $profile->id,
                'state_id' => $city->state_id,
                'city_id' => $city->id,
                'is_primary' => true,
            ]);

            LawyerAvailability::query()->where('lawyer_profile_id', $profile->id)->delete();
            foreach (range(1, 6) as $day) {
                LawyerAvailability::query()->create([
                    'lawyer_profile_id' => $profile->id,
                    'day_of_week' => $day,
                    'start_time' => '09:00:00',
                    'end_time' => '18:00:00',
                    'timezone' => 'Asia/Kolkata',
                    'is_active' => true,
                ]);
            }

            LawyerPresence::query()->updateOrCreate(['lawyer_profile_id' => $profile->id], [
                'status' => $spec['presence'],
                'current_load' => 0,
                'max_concurrent' => 2,
                'auto_assign_enabled' => ($spec['is_active'] ?? true),
                'last_seen_at' => $spec['presence'] === 'online' ? now() : now()->subHours(2),
                'version' => 1,
            ]);

            if ($spec['wallet'] !== null) {
                [$available, $pending, $lifetime] = $spec['wallet'];
                LawyerWallet::query()->updateOrCreate(['lawyer_profile_id' => $profile->id], [
                    'currency' => 'INR',
                    'available_minor' => $available,
                    'pending_minor' => $pending,
                    'lifetime_earned_minor' => $lifetime,
                    'version' => 3,
                ]);
            }
        }

        $this->seedLawyerPriceRules();
    }

    private function seedLawyerPriceRules(): void
    {
        $rules = [
            'meera' => [
                'chat' => [15 => 69900, 30 => 139800, 45 => 209700],
                'voice' => [15 => 99900, 30 => 199800, 45 => 299700],
                'video' => [15 => 129900, 30 => 259800, 45 => 389700],
            ],
            'arjun' => [
                'chat' => [15 => 59900, 30 => 119800, 45 => 179700],
                'voice' => [15 => 89900, 30 => 179800, 45 => 269700],
            ],
        ];

        foreach ($rules as $lawyerKey => $typeRules) {
            $profile = $this->lawyers[$lawyerKey];

            foreach ($typeRules as $typeCode => $durations) {
                $type = $this->type($typeCode);

                foreach ($durations as $duration => $amount) {
                    PriceRule::query()->updateOrCreate([
                        'scope_type' => 'lawyer',
                        'scope_id' => $profile->id,
                        'consultation_type_id' => $type->id,
                        'duration_minutes' => $duration,
                        'effective_from' => '2025-01-01 00:00:00+00',
                    ], [
                        'amount_minor' => $amount,
                        'currency' => 'INR',
                        'is_active' => true,
                        'created_by' => $this->admin->id,
                    ]);
                }
            }
        }
    }

    private function seedBanners(): void
    {
        $baseUrl = rtrim((string) config('app.url'), '/');

        $banners = [
            [
                'title' => 'Talk to a verified advocate',
                'subtitle' => 'Fixed 15, 30 or 45-minute sessions from ₹499',
                'image_url' => $baseUrl.'/demo/banners/consult-advocate.png',
                'link_url' => $baseUrl.'/demo/offers',
                'sort_order' => 1,
            ],
            [
                'title' => 'AI Lawyer, always on',
                'subtitle' => 'Understand your options in English or Hindi',
                'image_url' => $baseUrl.'/demo/banners/ai-lawyer.png',
                'link_url' => null,
                'sort_order' => 2,
            ],
            [
                'title' => '₹200 off your first advice',
                'subtitle' => 'Use code FIRST200 at checkout',
                'image_url' => $baseUrl.'/demo/banners/first-offer.png',
                'link_url' => null,
                'sort_order' => 3,
            ],
        ];

        foreach ($banners as $banner) {
            HomepageBanner::query()->updateOrCreate(['title' => $banner['title']], $banner + [
                'placement' => 'home',
                'is_active' => true,
                'starts_at' => now()->subDays(2),
                'ends_at' => now()->addDays(90),
            ]);
        }
    }

    private function seedCoupons(): void
    {
        $offers = [
            [
                'code' => 'FIRST200',
                'title' => '₹200 off your first service',
                'description' => 'Flat ₹200 discount on a first paid service order.',
                'discount_type' => 'fixed',
                'discount_value' => 20000,
                'max_discount_minor' => null,
                'min_order_minor' => 49900,
                'usage_limit' => 500,
                'per_user_limit' => 1,
                'applies_to_service' => 'all',
                'first_purchase_only' => true,
                'is_active' => true,
                'ends_at' => now()->addDays(90),
            ],
            [
                'code' => 'FAMILY10',
                'title' => '10% off family consultations',
                'description' => 'Ten percent off any consultation, capped at ₹300.',
                'discount_type' => 'percent',
                'discount_value' => 10,
                'max_discount_minor' => 30000,
                'min_order_minor' => 99900,
                'usage_limit' => 200,
                'per_user_limit' => 2,
                'applies_to_service' => 'consultation',
                'first_purchase_only' => false,
                'is_active' => true,
                'ends_at' => now()->addDays(45),
            ],
            [
                'code' => 'AI50',
                'title' => '₹50 off AI credits',
                'description' => 'Flat ₹50 discount on any AI credit package.',
                'discount_type' => 'fixed',
                'discount_value' => 5000,
                'max_discount_minor' => null,
                'min_order_minor' => 49900,
                'usage_limit' => 300,
                'per_user_limit' => 3,
                'applies_to_service' => 'ai_credits',
                'first_purchase_only' => false,
                'is_active' => true,
                'ends_at' => now()->addDays(60),
            ],
            [
                'code' => 'EXPIRED50',
                'title' => 'Expired launch offer',
                'description' => 'Kept inactive so the admin coupon screen shows an expired campaign.',
                'discount_type' => 'fixed',
                'discount_value' => 5000,
                'max_discount_minor' => null,
                'min_order_minor' => 49900,
                'usage_limit' => 100,
                'per_user_limit' => 1,
                'applies_to_service' => 'all',
                'first_purchase_only' => false,
                'is_active' => false,
                'ends_at' => now()->subDays(10),
            ],
        ];

        foreach ($offers as $offer) {
            PromotionalOffer::query()->updateOrCreate(['code' => $offer['code']], $offer + [
                'used_count' => 0,
                'starts_at' => now()->subDays(5),
                'combinable' => false,
                'customer_group' => 'all',
                'metadata' => ['demo' => true],
            ]);
        }
    }

    private function seedPricingFloor(): void
    {
        SystemSetting::query()->updateOrCreate(['key' => 'pricing.chat_min_amount_minor'], [
            'value' => [
                'value' => 39900,
                'description' => 'Minimum base chat consultation price accepted from administrators and lawyers, in paise.',
                'is_public' => false,
            ],
            'description' => 'Minimum base chat consultation price in paise (₹399).',
            'is_public' => false,
            'updated_by' => $this->admin->id,
        ]);
    }

    private function seedConsultations(): void
    {
        $primary = $this->customers['primary'];
        $priya = $this->customers['priya'];
        $rahul = $this->customers['rahul'];
        $meera = $this->lawyers['meera'];
        $arjun = $this->lawyers['arjun'];
        $kavita = $this->lawyers['kavita'];
        $sameer = $this->lawyers['sameer'];
        $ananya = $this->lawyers['ananya'];

        $upcoming = $this->consultation(
            1001,
            $primary,
            $meera,
            'video',
            'Divorce',
            'appointment',
            'accepted',
            30,
            199800,
            [
                'requested_at' => now()->subDays(2),
                'scheduled_at' => now()->addDays(2)->setTime(11, 0),
                'accepted_at' => now()->subDay(),
            ],
            ['metadata' => ['demo' => true, 'notes' => 'Discuss mutual consent divorce timeline and asset division.']],
        );

        $active = $this->consultation(
            1002,
            $primary,
            $kavita,
            'chat',
            'Bail',
            'instant',
            'active',
            15,
            49900,
            [
                'requested_at' => now()->subMinutes(25),
                'accepted_at' => now()->subMinutes(22),
                'started_at' => now()->subMinutes(20),
                'expires_at' => now()->addMinutes(10),
            ],
            ['metadata' => ['demo' => true, 'notes' => 'My brother was detained last night; need bail guidance.']],
        );

        $completedFamily = $this->consultation(
            1003,
            $primary,
            $meera,
            'chat',
            'Child Custody',
            'instant',
            'completed',
            15,
            49900,
            [
                'requested_at' => now()->subDays(4),
                'accepted_at' => now()->subDays(4)->addMinutes(2),
                'started_at' => now()->subDays(4)->addMinutes(4),
                'ended_at' => now()->subDays(4)->addMinutes(19),
            ],
            ['metadata' => ['demo' => true, 'notes' => 'Weekend custody schedule and school admission consent.']],
        );

        $completedEmployment = $this->consultation(
            1004,
            $primary,
            $ananya,
            'voice',
            'Employment Contract',
            'appointment',
            'completed',
            30,
            159800,
            [
                'requested_at' => now()->subDays(11),
                'scheduled_at' => now()->subDays(10)->setTime(16, 0),
                'accepted_at' => now()->subDays(11)->addHours(2),
                'started_at' => now()->subDays(10)->setTime(16, 2),
                'ended_at' => now()->subDays(10)->setTime(16, 31),
            ],
            ['metadata' => ['demo' => true, 'notes' => 'Review non-compete and notice period in offer letter.']],
        );

        $completedCorporate = $this->consultation(
            1005,
            $primary,
            $arjun,
            'video',
            'Contract Dispute',
            'appointment',
            'completed',
            45,
            299700,
            [
                'requested_at' => now()->subDays(22),
                'scheduled_at' => now()->subDays(20)->setTime(12, 0),
                'accepted_at' => now()->subDays(21),
                'started_at' => now()->subDays(20)->setTime(12, 3),
                'ended_at' => now()->subDays(20)->setTime(12, 47),
            ],
            ['metadata' => ['demo' => true, 'notes' => 'Vendor failed to deliver software; termination and damages.']],
        );

        $cancelled = $this->consultation(
            1006,
            $primary,
            $sameer,
            'chat',
            'Tenancy Dispute',
            'appointment',
            'cancelled',
            15,
            49900,
            [
                'requested_at' => now()->subDays(3),
                'scheduled_at' => now()->addDay()->setTime(10, 0),
                'accepted_at' => now()->subDays(2),
            ],
            [
                'cancellation_reason' => 'Client resolved the issue with the landlord directly.',
                'cancelled_by' => $primary->id,
                'metadata' => ['demo' => true, 'notes' => 'Security deposit not returned after vacating flat.'],
            ],
        );

        $priyaFamily = $this->consultation(
            1007,
            $priya,
            $meera,
            'chat',
            'Maintenance',
            'instant',
            'completed',
            15,
            49900,
            [
                'requested_at' => now()->subDays(8),
                'accepted_at' => now()->subDays(8)->addMinute(),
                'started_at' => now()->subDays(8)->addMinutes(3),
                'ended_at' => now()->subDays(8)->addMinutes(17),
            ],
            ['metadata' => ['demo' => true, 'notes' => 'Interim maintenance amount for two children.']],
        );

        $rahulBail = $this->consultation(
            1008,
            $rahul,
            $kavita,
            'video',
            'Criminal Defense',
            'appointment',
            'completed',
            30,
            199800,
            [
                'requested_at' => now()->subDays(15),
                'scheduled_at' => now()->subDays(14)->setTime(18, 0),
                'accepted_at' => now()->subDays(15)->addHours(4),
                'started_at' => now()->subDays(14)->setTime(18, 2),
                'ended_at' => now()->subDays(14)->setTime(18, 33),
            ],
            ['metadata' => ['demo' => true, 'notes' => 'Anticipatory bail in a commercial cheating complaint.']],
        );

        $awaitingAssignment = $this->consultation(
            1009,
            $rahul,
            null,
            'chat',
            'Cyber Crime',
            'instant',
            'awaiting_assignment',
            15,
            49900,
            [
                'requested_at' => now()->subMinutes(4),
                'expires_at' => now()->addMinutes(11),
            ],
            ['metadata' => ['demo' => true, 'notes' => 'UPI fraud; bank has not reversed the debit.']],
        );

        $disputed = $this->consultation(
            1010,
            $primary,
            $sameer,
            'chat',
            'Land Title',
            'appointment',
            'disputed',
            30,
            99800,
            [
                'requested_at' => now()->subDays(30),
                'scheduled_at' => now()->subDays(28)->setTime(15, 0),
                'accepted_at' => now()->subDays(29),
                'started_at' => now()->subDays(28)->setTime(15, 2),
                'ended_at' => now()->subDays(28)->setTime(15, 31),
            ],
            ['metadata' => ['demo' => true, 'notes' => 'Ancestral property partition and mutation records.']],
        );

        $this->consultationMessages($active, [
            ['customer', $primary->id, 'Hello, my brother was detained by the police last night. What are the first steps for bail?'],
            ['lawyer', $kavita->user_id, 'Please share the police station, the sections mentioned in the notice, and whether he has been produced before a magistrate.'],
            ['customer', $primary->id, 'It is Parliament Street police station. They mentioned cheating under Section 318. He will be produced this evening.'],
            ['lawyer', $kavita->user_id, 'A bail application can be moved before the duty magistrate today. Keep identity proof, the notice copy and any transaction records ready.'],
            ['system', null, 'This chat is a legal consultation, not a substitute for a court order.'],
        ]);

        $this->consultationMessages($completedFamily, [
            ['customer', $primary->id, 'Can my ex-spouse take our daughter abroad without my consent?'],
            ['lawyer', $meera->user_id, 'For a school trip, consent is usually recorded in writing with dates and contact details. For relocation, a court order or written agreement is safer.'],
            ['customer', $primary->id, 'What should the written consent include?'],
            ['lawyer', $meera->user_id, 'Travel dates, destination, guardian details, return date and an emergency contact. Keep a signed copy and share it with the school.'],
        ]);

        $this->consultationMessages($completedCorporate, [
            ['customer', $primary->id, 'The vendor delivered six weeks late and the product is unusable. Can we terminate and claim damages?'],
            ['lawyer', $arjun->user_id, 'Check the cure period and limitation clause first. If the breach is material, issue a notice giving a short cure window and reserve your right to damages.'],
            ['customer', $primary->id, 'Does the limitation clause cap us at the fees paid?'],
            ['lawyer', $arjun->user_id, 'It may. Direct losses are usually recoverable; consequential loss depends on the wording. I have noted the clause for the written opinion.'],
        ]);

        $this->review($completedFamily, 5, 'Very clear and practical. The written checklist was exactly what I needed.', 3);
        $this->review($completedEmployment, 4, 'Helpful review of my offer letter. The call started a couple of minutes late.', 9);
        $this->review($completedCorporate, 5, 'Sharp commercial advice and a clear notice strategy.', 19);
        $this->review($priyaFamily, 5, 'Meera explained the maintenance calculation patiently in Hindi.', 7);
        $this->review($rahulBail, 4, 'Good guidance on the bail documents. Video quality dropped once.', 13);

        $this->consultationPayment(2001, $primary, $upcoming, 199800, 2);
        $this->consultationPayment(2002, $primary, $active, 49900, 0);
        $this->consultationPayment(2003, $primary, $completedFamily, 49900, 4);
        $this->consultationPayment(2004, $primary, $completedEmployment, 159800, 10);
        $this->consultationPayment(2005, $primary, $completedCorporate, 299700, 20);
        $this->consultationPayment(2006, $primary, $cancelled, 49900, 3, 'refunded');
        $this->consultationPayment(2007, $priya, $priyaFamily, 49900, 8);
        $this->consultationPayment(2008, $rahul, $rahulBail, 199800, 14);
        $this->consultationPayment(2009, $rahul, $awaitingAssignment, 49900, 0);
        $this->consultationPayment(2010, $primary, $disputed, 99800, 28);

        $this->invoice(3001, $primary, ['consultation_id' => $completedFamily->id, 'amount_minor' => 49900], 4);
        $this->invoice(3002, $primary, ['consultation_id' => $completedEmployment->id, 'amount_minor' => 159800], 10);
        $this->invoice(3003, $primary, ['consultation_id' => $completedCorporate->id, 'amount_minor' => 299700], 20);

        Refund::query()->updateOrCreate(
            ['public_id' => $this->demoId('REFUND', 9701)],
            [
                'payment_id' => Payment::query()->where('public_id', $this->demoId('PAYMENT', 2006))->value('id'),
                'consultation_id' => $cancelled->id,
                'amount_minor' => 49900,
                'currency' => 'INR',
                'reason' => 'Consultation cancelled before the scheduled slot.',
                'status' => 'completed',
                'requested_by' => $primary->id,
                'approved_by' => $this->admin->id,
                'provider_refund_id' => 'rfnd_demo_1006',
                'processed_at' => now()->subDays(2),
            ],
        );

        Dispute::query()->updateOrCreate(['public_id' => $this->demoId('DISPUTE', 9601)], [
            'consultation_id' => $disputed->id,
            'opened_by' => $primary->id,
            'reason' => 'The lawyer did not review the mutation documents shared before the call and ended the session early.',
            'status' => 'open',
        ]);

        $this->pendingEarning($meera, $completedFamily, 49900, 4, 'settled');
        $this->pendingEarning($ananya, $completedEmployment, 159800, 10, 'pending');
        $this->pendingEarning($arjun, $completedCorporate, 299700, 20, 'settled');
        $this->pendingEarning($meera, $priyaFamily, 49900, 8, 'settled');
        $this->pendingEarning($kavita, $rahulBail, 199800, 14, 'pending');
    }

    private function seedWrittenAdvice(): void
    {
        $primary = $this->customers['primary'];
        $priya = $this->customers['priya'];
        $meera = $this->lawyers['meera'];
        $arjun = $this->lawyers['arjun'];

        $fee = ServiceFee::query()->where('service_type', 'written_advice')->whereNull('subcategory_id')->firstOrFail();

        $pending = $this->writtenAdvice(
            5001,
            4001,
            $primary,
            null,
            $fee,
            'Property Dispute',
            'Notice for breach of rental agreement',
            'My tenant has not paid rent for four months and has sublet one room without consent. What notice should I send and what is the limitation period for recovery?',
            'awaiting_lawyer',
            2,
            ['response_deadline_at' => now()->addHours(20), 'delivery_deadline_at' => now()->addHours(72)],
            $primary->name,
        );

        $inProgress = $this->writtenAdvice(
            5002,
            4002,
            $primary,
            $meera,
            $fee,
            'Child Custody',
            'Maintenance and custody after separation',
            'We separated eight months ago. I have custody of our six-year-old and my spouse has stopped paying school fees. Can I claim interim maintenance and how is the amount calculated?',
            'in_progress',
            3,
            [
                'assigned_at' => now()->subDays(2),
                'response_deadline_at' => now()->subDays(2)->addHours(24),
                'delivery_deadline_at' => now()->addHours(36),
                'followups_used' => 1,
            ],
            $primary->name,
        );

        $delivered = $this->writtenAdvice(
            5003,
            4003,
            $primary,
            $arjun,
            $fee,
            'Termination',
            'Review of employment termination clause',
            'My employer terminated the contract citing restructuring and is offering one month salary. My notice period is three months. Is the clause enforceable and what can I claim?',
            'completed',
            2,
            [
                'assigned_at' => now()->subDays(9),
                'response_deadline_at' => now()->subDays(9)->addHours(24),
                'delivery_deadline_at' => now()->subDays(7),
                'delivered_at' => now()->subDays(8),
                'completed_at' => now()->subDays(7),
                'followups_used' => 1,
            ],
            $primary->name,
        );

        $deliveredDeliverable = $this->attachment(
            7004,
            $arjun->user,
            'termination-clause-opinion.txt',
            $this->opinionText(),
            'text/plain',
            'written_advice_deliverable',
        );

        $delivered->update(['deliverable_attachment_id' => $deliveredDeliverable->id]);

        $this->writtenAdvice(
            5004,
            4004,
            $priya,
            $meera,
            $fee,
            'Divorce',
            'Steps for a mutual consent divorce',
            'Both of us agree to separate. We have no children and no disputed property. What is the current mutual consent divorce process in Maharashtra?',
            'delivered',
            2,
            [
                'assigned_at' => now()->subDays(5),
                'response_deadline_at' => now()->subDays(5)->addHours(24),
                'delivery_deadline_at' => now()->subDays(2),
                'delivered_at' => now()->subDay(),
            ],
            $priya->name,
        );

        $this->writtenAdviceMessages($pending, [
            ['system', null, 'system', 'Your request has been received and is awaiting an advocate.'],
        ], now()->subHours(5));

        $this->writtenAdviceMessages($inProgress, [
            ['customer', $primary->id, 'question', 'We separated eight months ago. I have custody of our six-year-old and my spouse has stopped paying school fees. Can I claim interim maintenance and how is the amount calculated?'],
            ['lawyer', $meera->user_id, 'answer', 'Yes. An application under Section 125 CrPC (now Section 144 BNSS) can seek interim maintenance for the child and yourself. Courts usually consider the child’s school fees, medical costs, your income and the non-custodial parent’s income. I will set out the documents and a realistic monthly figure in the written opinion.'],
            ['system', null, 'system', 'An advocate has accepted your request.'],
            ['customer', $primary->id, 'follow_up', 'Should I attach the school fee receipts and my salary slips for the last six months?'],
            ['lawyer', $meera->user_id, 'answer', 'Yes, attach the last twelve months of fee receipts, both salary slips and the separation date. That is enough for the interim application.'],
        ], now()->subDays(2));

        $this->writtenAdviceMessages($delivered, [
            ['customer', $primary->id, 'question', 'My employer terminated the contract citing restructuring and is offering one month salary. My notice period is three months. Is the clause enforceable and what can I claim?'],
            ['system', null, 'system', 'An advocate has accepted your request.'],
            ['lawyer', $arjun->user_id, 'answer', 'A clause that allows the employer to pay in lieu of notice is generally enforceable if it is clear and applies equally. However, a unilateral right to terminate without cause may still be challenged. Please see the attached opinion for the notice strategy and settlement range.'],
        ], now()->subDays(8));

        $this->writtenAdviceDeliverableMessage($delivered, $arjun, $deliveredDeliverable);

        $this->invoice(3004, $primary, [
            'service_order_id' => $delivered->service_order_id,
            'amount_minor' => 99900,
        ], 8);

        $this->pendingEarning($arjun, null, 99900, 7, 'pending', $delivered->service_order_id);
    }

    private function seedDocumentAnalysis(): void
    {
        $primary = $this->customers['primary'];
        $priya = $this->customers['priya'];
        $rahul = $this->customers['rahul'];
        $meera = $this->lawyers['meera'];

        $rental = $this->attachment(7001, $primary, 'rental-agreement.txt', $this->rentalAgreementText(), 'text/plain', 'document_analysis');
        $employment = $this->attachment(7002, $priya, 'employment-contract.txt', $this->employmentContractText(), 'text/plain', 'document_analysis');
        $loan = $this->attachment(7003, $rahul, 'loan-agreement.txt', $this->loanAgreementText(), 'text/plain', 'document_analysis');

        $reviewOrder = DocumentAnalysisOrder::query()->updateOrCreate(
            ['public_id' => $this->demoId('ANALYSIS', 6001)],
            [
                'user_id' => $primary->id,
                'attachment_id' => $rental->id,
                'service_order_id' => $this->serviceOrder(4101, $primary, 'document_analysis_review', 'paid', 99900, 19900, ['paid_at' => now()->subDays(3)])->id,
                'assigned_lawyer_id' => null,
                'language' => 'en',
                'lawyer_review_requested' => true,
                'status' => 'completed',
                'retention_until' => now()->addDays(27),
                'completed_at' => now()->subDays(3),
            ],
        );

        $this->documentAnalysisResult($reviewOrder, 6101, [
            'classification' => 'Residential rental agreement (11 months)',
            'parties' => [
                ['name' => 'Demo Customer', 'role' => 'Landlord'],
                ['name' => 'Nikhil Deshpande', 'role' => 'Tenant'],
            ],
            'dates' => [
                ['label' => 'Agreement date', 'value' => '2025-04-01'],
                ['label' => 'Term', 'value' => '1 April 2025 to 28 February 2026'],
            ],
            'clauses' => [
                'Rent of ₹52,000 per month payable by the fifth day.',
                'Security deposit of ₹1,56,000 refundable within 30 days.',
                'Tenant may not sublet without written consent.',
            ],
            'provisions' => [
                'Section 108, Transfer of Property Act (rights and liabilities of lessor and lessee).',
                'Maharashtra Rent Control Act, 1999 for eviction procedure.',
            ],
            'risks' => [
                'No clause fixes a late payment penalty.',
                'Deposit refund timeline does not address deductions.',
                'Subletting restriction has no consequence for breach.',
            ],
            'missing_information' => [
                'Property registration number and society NOC.',
                'Inventory list signed by both parties.',
            ],
            'next_steps' => [
                'Issue a written demand for arrears and revoke consent to sublet.',
                'Consider a registered leave-and-licence agreement for a longer term.',
            ],
            'advocate_reviewed' => false,
            'advocate_reviewed_by' => null,
            'metadata' => ['demo' => true, 'pages' => 8],
        ], now()->subDays(3));

        $aiOrder = DocumentAnalysisOrder::query()->updateOrCreate(
            ['public_id' => $this->demoId('ANALYSIS', 6002)],
            [
                'user_id' => $priya->id,
                'attachment_id' => $employment->id,
                'service_order_id' => $this->serviceOrder(4102, $priya, 'document_analysis', 'completed', 39900, 0, ['paid_at' => now()->subDays(6), 'completed_at' => now()->subDays(6)])->id,
                'assigned_lawyer_id' => null,
                'language' => 'en',
                'lawyer_review_requested' => false,
                'status' => 'completed',
                'retention_until' => now()->addDays(24),
                'completed_at' => now()->subDays(6),
            ],
        );

        $this->documentAnalysisResult($aiOrder, 6102, [
            'classification' => 'Private sector employment contract',
            'parties' => [
                ['name' => 'Priya Sharma', 'role' => 'Employee'],
                ['name' => 'Northstar Analytics Pvt Ltd', 'role' => 'Employer'],
            ],
            'dates' => [
                ['label' => 'Joining date', 'value' => '2025-06-16'],
                ['label' => 'Probation end', 'value' => '2025-12-15'],
            ],
            'clauses' => [
                'Three-month notice period during probation.',
                '12-month non-compete limited to named competitors.',
                'Arbitration seat at Bengaluru.',
            ],
            'provisions' => [
                'Indian Contract Act, 1872 — restraint of trade.',
                'Arbitration and Conciliation Act, 1996.',
            ],
            'risks' => [
                'Non-compete may be difficult to enforce after employment ends.',
                'Notice period is longer than the statutory minimum.',
            ],
            'missing_information' => [
                'Employee handbook and stock option schedule.',
            ],
            'next_steps' => [
                'Request the full handbook before signing.',
                'Negotiate a shorter notice period during probation.',
            ],
            'advocate_reviewed' => false,
            'advocate_reviewed_by' => null,
            'metadata' => ['demo' => true, 'pages' => 5],
        ], now()->subDays(6));

        $assignedOrder = DocumentAnalysisOrder::query()->updateOrCreate(
            ['public_id' => $this->demoId('ANALYSIS', 6003)],
            [
                'user_id' => $rahul->id,
                'attachment_id' => $loan->id,
                'service_order_id' => $this->serviceOrder(4103, $rahul, 'document_analysis_review', 'completed', 99900, 19900, ['paid_at' => now()->subDays(5), 'completed_at' => now()->subDays(4)])->id,
                'assigned_lawyer_id' => $meera->user_id,
                'language' => 'en',
                'lawyer_review_requested' => true,
                'status' => 'completed',
                'retention_until' => now()->addDays(25),
                'completed_at' => now()->subDays(4),
            ],
        );

        $this->documentAnalysisResult($assignedOrder, 6103, [
            'classification' => 'Unsecured personal loan agreement',
            'parties' => [
                ['name' => 'Rahul Verma', 'role' => 'Borrower'],
                ['name' => 'Poonam Verma', 'role' => 'Lender'],
            ],
            'dates' => [
                ['label' => 'Loan date', 'value' => '2025-02-10'],
                ['label' => 'Repayment due', 'value' => '2026-02-09'],
            ],
            'clauses' => [
                'Interest at 12% per annum, simple.',
                'No prepayment penalty after six months.',
                'Disputes subject to Delhi courts.',
            ],
            'provisions' => [
                'Indian Contract Act, 1872.',
                'Limitation Act, 1963 — three-year limitation for money claims.',
            ],
            'risks' => [
                'No security or guarantor.',
                'Interest calculation method is not illustrated.',
            ],
            'missing_information' => [
                'Bank transfer proof for the principal amount.',
            ],
            'next_steps' => [
                'Attach bank statements and a repayment schedule.',
                'Record part-payments in writing.',
            ],
            'advocate_reviewed' => true,
            'advocate_reviewed_by' => $meera->user_id,
            'advocate_reviewed_at' => now()->subDays(4)->addHours(3),
            'metadata' => ['demo' => true, 'pages' => 4],
        ], now()->subDays(5));

        $this->pendingEarning($meera, null, 99900, 4, 'settled', $assignedOrder->service_order_id);
    }

    private function seedDrafting(): void
    {
        $primary = $this->customers['primary'];
        $priya = $this->customers['priya'];
        $rahul = $this->customers['rahul'];
        $meera = $this->lawyers['meera'];

        $awaiting = DraftingOrder::query()->updateOrCreate(
            ['public_id' => $this->demoId('DRAFT', 8001)],
            [
                'user_id' => $primary->id,
                'service_order_id' => $this->serviceOrder(4201, $primary, 'drafting', 'paid', 149900, 29900, ['paid_at' => now()->subHours(8)])->id,
                'assigned_lawyer_id' => null,
                'draft_type' => 'Rental agreement',
                'language' => 'en',
                'inputs' => [
                    'summary' => 'Leave and licence for a 2BHK flat in Bandra.',
                    'details' => '11-month term, ₹65,000 monthly rent, ₹1,95,000 deposit, no subletting.',
                ],
                'status' => 'awaiting_review',
            ],
        );

        $this->draftingVersion($awaiting, 1, 'ai', null, $this->draftText('Rental agreement'), false, null, null);

        $delivered = DraftingOrder::query()->updateOrCreate(
            ['public_id' => $this->demoId('DRAFT', 8002)],
            [
                'user_id' => $priya->id,
                'service_order_id' => $this->serviceOrder(4202, $priya, 'drafting', 'delivered', 149900, 29900, ['paid_at' => now()->subDays(5), 'completed_at' => now()->subDays(3)])->id,
                'assigned_lawyer_id' => $meera->user_id,
                'draft_type' => 'Legal notice',
                'language' => 'en',
                'inputs' => [
                    'summary' => 'Demand notice for unpaid maintenance.',
                    'details' => 'Six months of arrears at ₹25,000 per month; 15-day demand period.',
                ],
                'status' => 'delivered',
                'approved_at' => now()->subDays(4),
                'delivered_at' => now()->subDays(3),
            ],
        );

        $this->draftingVersion($delivered, 1, 'ai', null, $this->draftText('Legal notice — first draft'), false, null, null);
        $this->draftingVersion($delivered, 2, 'lawyer', $meera->user_id, $this->draftText('Legal notice — advocate approved'), true, $meera->user_id, now()->subDays(4));

        $review = DraftingOrder::query()->updateOrCreate(
            ['public_id' => $this->demoId('DRAFT', 8003)],
            [
                'user_id' => $rahul->id,
                'service_order_id' => $this->serviceOrder(4203, $rahul, 'drafting', 'in_progress', 149900, 29900, ['paid_at' => now()->subDays(2)])->id,
                'assigned_lawyer_id' => $meera->user_id,
                'draft_type' => 'Loan agreement',
                'language' => 'en',
                'inputs' => [
                    'summary' => 'Interest-free family loan of ₹8,00,000.',
                    'details' => 'Repayment in 16 quarterly instalments; no security.',
                ],
                'status' => 'lawyer_review',
            ],
        );

        $this->draftingVersion($review, 1, 'ai', null, $this->draftText('Loan agreement — AI draft'), false, null, null);

        $this->invoice(3005, $priya, [
            'service_order_id' => $delivered->service_order_id,
            'amount_minor' => 149900,
        ], 3);

        $this->pendingEarning($meera, null, 149900, 3, 'settled', $delivered->service_order_id);
    }

    private function seedAiConversations(): void
    {
        $primary = $this->customers['primary'];

        $cheque = AiConversation::query()->updateOrCreate(
            ['public_id' => $this->demoId('AICHAT', 9001)],
            [
                'user_id' => $primary->id,
                'language' => 'en',
                'title' => 'Cheque bounce and Section 138 notice',
                'status' => 'active',
                'followup_limit' => 2,
                'message_count' => 4,
            ],
        );

        $this->aiMessages($cheque, [
            ['user', 'A cheque for ₹1,20,000 was returned unpaid for insufficient funds. What are my options?'],
            ['assistant', 'You can send a written demand notice within 30 days of receiving the bank memo. The drawer then has 15 days to pay. If they do not, a complaint under Section 138 of the Negotiable Instruments Act can be filed within one month after the 15-day period. Keep the original cheque, bank memo and proof of delivery of the notice.'],
            ['user', 'Should the notice be sent by registered post or courier?'],
            ['assistant', 'Registered post with acknowledgement due is the safest option. A courier with proof of delivery is also accepted, but retain the receipt, tracking record and a copy of the notice.'],
        ]);

        $deposit = AiConversation::query()->updateOrCreate(
            ['public_id' => $this->demoId('AICHAT', 9002)],
            [
                'user_id' => $primary->id,
                'language' => 'en',
                'title' => 'Security deposit not refunded',
                'status' => 'active',
                'followup_limit' => 2,
                'message_count' => 1,
            ],
        );

        $this->aiMessages($deposit, [
            ['user', 'My landlord is refusing to return a ₹1,50,000 security deposit after I vacated the flat. What can I do?'],
            ['assistant', 'Start with a written demand referring to the deposit clause and the handover date. If there are no proven deductions, you can send a legal notice and then file a summary suit or a consumer complaint depending on the facts. Keep the vacating photos, meter readings and bank statements showing the original transfer.'],
        ]);

        foreach ([1, 2, 3] as $index) {
            AiUsageLog::query()->updateOrCreate(
                ['public_id' => $this->demoId('AIUSE', 9200 + $index)],
                [
                    'user_id' => $primary->id,
                    'request_id' => 'demo-ai-request-'.$index,
                    'provider' => 'openai_compatible',
                    'model' => 'gpt-4o-mini',
                    'prompt_tokens' => 420 + ($index * 35),
                    'completion_tokens' => 180 + ($index * 20),
                    'cost_minor' => 0,
                    'status' => 'success',
                    'latency_ms' => 1200 + ($index * 150),
                    'metadata' => ['demo' => true],
                    'created_at' => now()->subDays(4 - $index),
                ],
            );
        }

        $creditOrder = $this->serviceOrder(4401, $primary, 'ai_credits', 'completed', 49900, 0, [
            'paid_at' => now()->subDays(6),
            'completed_at' => now()->subDays(6),
            'price_snapshot' => [
                'service_type' => 'ai_credits',
                'ai_credit_package' => ['code' => 'STARTER10', 'credits' => 10],
            ],
        ]);

        $this->payment(2011, $primary, [
            'consultation_id' => null,
            'service_order_id' => $creditOrder->id,
            'amount_minor' => 49900,
            'tax_minor' => 0,
            'total_minor' => 49900,
            'status' => 'captured',
            'captured_at' => now()->subDays(6),
        ]);

        $account = CustomerCreditAccount::query()->updateOrCreate(['user_id' => $primary->id], [
            'balance' => 25,
            'lifetime_purchased' => 30,
            'lifetime_granted' => 0,
            'version' => 7,
        ]);

        $transactions = [
            [9301, 'purchase', 30, 30, 'AI credit package', $creditOrder->id],
            [9302, 'debit', 1, 29, 'AI question', null],
            [9303, 'debit', 1, 28, 'AI question', null],
            [9304, 'debit', 1, 27, 'AI question', null],
            [9305, 'debit', 1, 26, 'AI question', null],
            [9306, 'debit', 1, 25, 'AI question', null],
        ];

        foreach ($transactions as [$sequence, $type, $credits, $balanceAfter, $reason, $orderId]) {
            CreditTransaction::query()->updateOrCreate(
                ['public_id' => $this->demoId('CREDIT', $sequence)],
                [
                    'account_id' => $account->id,
                    'user_id' => $primary->id,
                    'type' => $type,
                    'credits' => $credits,
                    'balance_after' => $balanceAfter,
                    'reason' => $reason,
                    'idempotency_key' => 'demo-credit-'.$sequence,
                    'payment_id' => null,
                    'service_order_id' => $orderId,
                    'metadata' => ['demo' => true],
                    'created_at' => now()->subDays(6),
                ],
            );
        }
    }

    private function seedTickets(): void
    {
        $primary = $this->customers['primary'];
        $priya = $this->customers['priya'];
        $staff = User::query()->where('email', 'staff@demo.legaladvice.test')->firstOrFail();

        $refundTicket = Ticket::query()->updateOrCreate(['public_id' => $this->demoId('TICKET', 9501)], [
            'user_id' => $primary->id,
            'subject' => 'Refund not received for cancelled consultation',
            'category' => 'billing',
            'status' => 'pending',
            'priority' => 'high',
            'assignee_id' => $staff->id,
        ]);

        $this->ticketMessages($refundTicket, $primary, $staff, [
            ['customer', 'I cancelled the tenancy consultation on 27 November. The app shows refunded but I have not received the money.', now()->subDays(2)],
            ['staff', 'Thanks for reporting this. The refund reference is rfnd_demo_1006. It usually reaches the original payment method within five working days.', now()->subDay()],
            ['customer', 'It has been two days and my bank still shows nothing. Can you share the ARN?', now()->subHours(20)],
        ]);

        $uploadTicket = Ticket::query()->updateOrCreate(['public_id' => $this->demoId('TICKET', 9502)], [
            'user_id' => $priya->id,
            'subject' => 'Unable to upload a PDF on mobile data',
            'category' => 'technical',
            'status' => 'resolved',
            'priority' => 'normal',
            'assignee_id' => $staff->id,
        ]);

        $this->ticketMessages($uploadTicket, $priya, $staff, [
            ['customer', 'The document upload spins forever when I am on mobile data.', now()->subDays(6)],
            ['staff', 'Please update to version 1.0.0 and retry on Wi-Fi. The upload limit is 10 MB per document.', now()->subDays(5)],
            ['customer', 'The update fixed it, thank you.', now()->subDays(5)],
            ['staff', 'Closing this ticket. Reopen it if the issue returns.', now()->subDays(4), true],
        ]);
    }

    private function seedNotifications(): void
    {
        $primary = $this->customers['primary'];

        $notifications = [
            ['consultation.confirmed', 'Consultation confirmed', 'Your video consultation with Adv. Meera Iyer is confirmed for the scheduled slot.', false, 1],
            ['consultation.message', 'New message from Adv. Kavita Rao', 'Please share the police station and the sections mentioned in the notice.', false, 0],
            ['written_advice.delivered', 'Written advice delivered', 'Your opinion on the employment termination clause is ready to download.', true, 7],
            ['document_analysis.completed', 'Document analysis ready', 'The rental agreement analysis is ready. Advocate review is in progress.', true, 3],
            ['payment.captured', 'Payment successful', 'We received ₹499 for your chat consultation. Invoice INV-DEMO-3001 is available.', true, 4],
            ['review.request', 'How was your consultation?', 'Rate your chat with Adv. Meera Iyer to help other clients.', true, 3],
        ];

        foreach ($notifications as [$eventType, $title, $body, $read, $daysAgo]) {
            $notification = Notification::query()->updateOrCreate(
                ['user_id' => $primary->id, 'event_type' => $eventType, 'title' => $title],
                [
                    'channel' => 'in_app',
                    'body' => $body,
                    'data' => ['demo' => true],
                    'status' => $read ? 'read' : 'sent',
                    'read_at' => $read ? now()->subDays($daysAgo)->addHour() : null,
                    'sent_at' => now()->subDays($daysAgo),
                ],
            );

            $this->backdate('notifications', $notification->id, now()->subDays($daysAgo), false);
        }
    }

    private function seedLawyerFinance(): void
    {
        $meera = $this->lawyers['meera'];
        $arjun = $this->lawyers['arjun'];

        $meeraAccount = PayoutAccount::query()->updateOrCreate([
            'lawyer_profile_id' => $meera->id,
            'type' => 'bank',
        ], [
            'holder_name' => 'Meera Iyer',
            'bank_name' => 'HDFC Bank',
            'account_number_enc' => Crypt::encryptString('50100234567891'),
            'ifsc' => 'HDFC0000123',
            'upi_id_enc' => Crypt::encryptString('meera.iyer@okhdfcbank'),
            'is_verified' => true,
            'is_default' => true,
        ]);

        $arjunAccount = PayoutAccount::query()->updateOrCreate([
            'lawyer_profile_id' => $arjun->id,
            'type' => 'bank',
        ], [
            'holder_name' => 'Arjun Nair',
            'bank_name' => 'ICICI Bank',
            'account_number_enc' => Crypt::encryptString('004501234567'),
            'ifsc' => 'ICIC0000045',
            'upi_id_enc' => Crypt::encryptString('arjun.nair@okicici'),
            'is_verified' => true,
            'is_default' => true,
        ]);

        WithdrawalRequest::query()->updateOrCreate(['public_id' => $this->demoId('WITHDRAW', 9801)], [
            'lawyer_profile_id' => $meera->id,
            'payout_account_id' => $meeraAccount->id,
            'amount_minor' => 100000,
            'fee_minor' => 1000,
            'net_minor' => 99000,
            'currency' => 'INR',
            'status' => 'requested',
            'requested_at' => now()->subDay(),
            'metadata' => ['demo' => true],
        ]);

        WithdrawalRequest::query()->updateOrCreate(['public_id' => $this->demoId('WITHDRAW', 9802)], [
            'lawyer_profile_id' => $arjun->id,
            'payout_account_id' => $arjunAccount->id,
            'amount_minor' => 50000,
            'fee_minor' => 500,
            'net_minor' => 49500,
            'currency' => 'INR',
            'status' => 'paid',
            'requested_at' => now()->subDays(9),
            'reviewed_by' => $this->admin->id,
            'reviewed_at' => now()->subDays(8),
            'paid_at' => now()->subDays(7),
            'provider_reference' => 'payout_demo_9802',
            'metadata' => ['demo' => true],
        ]);
    }

    private function seedLawyerPriceRequests(): void
    {
        $meera = $this->lawyers['meera'];
        $sameer = $this->lawyers['sameer'];
        $chat = $this->type('chat');
        $video = $this->type('video');

        LawyerPriceChangeRequest::query()->updateOrCreate([
            'lawyer_profile_id' => $meera->id,
            'consultation_type_id' => $chat->id,
            'duration_minutes' => 15,
            'status' => 'requested',
        ], [
            'current_amount_minor' => 49900,
            'requested_amount_minor' => 69900,
            'currency' => 'INR',
            'lawyer_notes' => 'Family matters need more document review before the call.',
        ]);

        LawyerPriceChangeRequest::query()->updateOrCreate([
            'lawyer_profile_id' => $meera->id,
            'consultation_type_id' => $video->id,
            'duration_minutes' => 30,
            'status' => 'approved',
        ], [
            'current_amount_minor' => 199800,
            'requested_amount_minor' => 259800,
            'currency' => 'INR',
            'lawyer_notes' => 'Video consultations include a written summary for custody matters.',
            'admin_notes' => 'Approved. Price is within the published range.',
            'reviewed_by' => $this->admin->id,
            'reviewed_at' => now()->subDays(4),
        ]);

        LawyerPriceChangeRequest::query()->updateOrCreate([
            'lawyer_profile_id' => $sameer->id,
            'consultation_type_id' => $chat->id,
            'duration_minutes' => 30,
            'status' => 'rejected',
        ], [
            'current_amount_minor' => 49900,
            'requested_amount_minor' => 89900,
            'currency' => 'INR',
            'lawyer_notes' => 'Weekend availability premium.',
            'admin_notes' => 'Rejected because the requested increase is above the category benchmark.',
            'reviewed_by' => $this->admin->id,
            'reviewed_at' => now()->subDays(6),
        ]);
    }

    private function seedVerificationQueue(): void
    {
        $vikram = $this->lawyers['vikram'];

        $certificate = $this->attachment(
            7005,
            $vikram->user,
            'bar-certificate-vikram.txt',
            "Bar Council of Uttar Pradesh\nEnrolment No. UP/2019/08765\n\nThis is a demo verification document for local testing only.\n",
            'text/plain',
            'verification_document',
        );

        LawyerVerificationDocument::query()->updateOrCreate([
            'lawyer_profile_id' => $vikram->id,
            'document_type' => 'bar_certificate',
        ], [
            'attachment_id' => $certificate->id,
            'document_number_enc' => Crypt::encryptString('UP/2019/08765'),
            'issued_on' => '2019-08-14',
            'expires_on' => null,
            'status' => 'pending',
        ]);
    }

    /**
     * @param  array<string, mixed>  $times
     * @param  array<string, mixed>  $extra
     */
    private function consultation(
        int $sequence,
        User $customer,
        ?LawyerProfile $lawyer,
        string $typeCode,
        string $subcategoryName,
        string $mode,
        string $status,
        int $durationMinutes,
        int $amountMinor,
        array $times = [],
        array $extra = [],
    ): Consultation {
        $type = $this->type($typeCode);
        $subcategory = $this->subcategory($subcategoryName);
        $commission = intdiv($amountMinor * 20, 100);
        $requestedAt = $times['requested_at'] ?? now()->subDays(3);

        $defaults = [
            'customer_id' => $customer->id,
            'lawyer_profile_id' => $lawyer?->id,
            'consultation_type_id' => $type->id,
            'category_id' => $subcategory->category_id,
            'subcategory_id' => $subcategory->id,
            'mode' => $mode,
            'status' => $status,
            'priority' => 0,
            'requested_at' => $requestedAt,
            'scheduled_at' => $times['scheduled_at'] ?? null,
            'accepted_at' => $times['accepted_at'] ?? null,
            'started_at' => $times['started_at'] ?? null,
            'ended_at' => $times['ended_at'] ?? null,
            'expires_at' => $times['expires_at'] ?? null,
            'expected_duration_minutes' => $durationMinutes,
            'billed_minutes' => $status === 'completed' ? $durationMinutes : ($status === 'active' ? $durationMinutes : 0),
            'actual_duration_minutes' => $status === 'completed' ? $durationMinutes : null,
            'price_snapshot' => [
                'consultation_type' => ['id' => $type->id, 'code' => $type->code, 'billing_mode' => 'fixed_block'],
                'subcategory' => ['id' => $subcategory->id, 'category_id' => $subcategory->category_id],
                'price_rule' => null,
                'package' => null,
                'tax_rule' => null,
                'commission_rule' => ['rate_bps' => 2000],
                'commission_minor' => $commission,
                'duration_units' => 1,
            ],
            'tax_snapshot' => [],
            'commission_snapshot' => ['rate_bps' => 2000],
            'total_minor' => $amountMinor,
            'tax_minor' => 0,
            'platform_commission_minor' => $commission,
            'lawyer_payout_minor' => $amountMinor - $commission,
            'currency' => 'INR',
            'assignment_attempts' => $lawyer === null ? 2 : 1,
            'metadata' => ['demo' => true],
        ];

        $consultation = Consultation::query()->updateOrCreate(
            ['public_id' => $this->demoId('CONSULT', $sequence)],
            array_replace_recursive($defaults, $extra),
        );

        // `requested_at` is intentionally not mass assignable, so restore it
        // after the insert to keep the demo timeline realistic.
        DB::table('consultations')->where('id', $consultation->id)->update([
            'requested_at' => $requestedAt,
        ]);

        return $consultation;
    }

    /**
     * @param  array<int, array{0: string, 1: int|null, 2: string}>  $messages
     */
    private function consultationMessages(Consultation $consultation, array $messages): void
    {
        ConsultationMessage::query()->where('consultation_id', $consultation->id)->forceDelete();

        $base = $consultation->started_at ?? $consultation->requested_at ?? now();

        foreach ($messages as $index => [$senderType, $senderId, $body]) {
            ConsultationMessage::query()->create([
                'consultation_id' => $consultation->id,
                'sender_type' => $senderType,
                'sender_user_id' => $senderId,
                'body' => $body,
                'is_read' => true,
                'sent_at' => $base->copy()->addMinutes($index * 2),
            ]);
        }
    }

    private function review(Consultation $consultation, int $rating, string $comment, int $daysAgo): void
    {
        $review = ConsultationReview::query()->updateOrCreate(['consultation_id' => $consultation->id], [
            'customer_id' => $consultation->customer_id,
            'lawyer_profile_id' => $consultation->lawyer_profile_id,
            'rating' => $rating,
            'comment' => $comment,
            'status' => 'published',
            'moderated_by' => $this->admin->id,
            'moderated_at' => now()->subDays($daysAgo)->addDay(),
        ]);

        $this->backdate('consultation_reviews', $review->id, now()->subDays($daysAgo));
    }

    private function consultationPayment(
        int $sequence,
        User $customer,
        Consultation $consultation,
        int $amount,
        int $daysAgo,
        string $status = 'captured',
    ): Payment {
        return Payment::query()->updateOrCreate(['public_id' => $this->demoId('PAYMENT', $sequence)], [
            'consultation_id' => $consultation->id,
            'service_order_id' => null,
            'customer_id' => $customer->id,
            'amount_minor' => $amount,
            'tax_minor' => 0,
            'total_minor' => $amount,
            'discount_minor' => 0,
            'currency' => 'INR',
            'provider' => 'razorpay',
            'provider_order_id' => 'order_demo_'.$sequence,
            'provider_payment_id' => 'pay_demo_'.$sequence,
            'method' => $sequence % 2 === 0 ? 'card' : 'upi',
            'status' => $status,
            'authorized_at' => now()->subDays($daysAgo),
            'captured_at' => $status === 'captured' ? now()->subDays($daysAgo) : null,
            'metadata' => ['demo' => true],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function payment(int $sequence, User $customer, array $data): Payment
    {
        return Payment::query()->updateOrCreate(['public_id' => $this->demoId('PAYMENT', $sequence)], array_merge([
            'customer_id' => $customer->id,
            'currency' => 'INR',
            'provider' => 'razorpay',
            'provider_order_id' => 'order_demo_'.$sequence,
            'provider_payment_id' => 'pay_demo_'.$sequence,
            'method' => 'upi',
            'status' => 'captured',
            'discount_minor' => 0,
            'authorized_at' => now()->subDays(2),
            'captured_at' => now()->subDays(2),
            'metadata' => ['demo' => true],
        ], $data));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function invoice(int $sequence, User $customer, array $data, int $daysAgo): Invoice
    {
        return Invoice::query()->updateOrCreate(['public_id' => $this->demoId('INVOICE', $sequence)], array_merge([
            'invoice_type' => 'customer',
            'subject_user_id' => $customer->id,
            'consultation_id' => null,
            'service_order_id' => null,
            'amount_minor' => 0,
            'tax_minor' => 0,
            'currency' => 'INR',
            'issued_at' => now()->subDays($daysAgo),
        ], $data));
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function serviceOrder(
        int $sequence,
        User $customer,
        string $serviceType,
        string $status,
        int $amountMinor,
        int $commissionMinor,
        array $extra = [],
    ): ServiceOrder {
        $paid = in_array($status, ['paid', 'in_progress', 'delivered', 'completed'], true);

        return ServiceOrder::query()->updateOrCreate(['public_id' => $this->demoId('SERVICE', $sequence)], array_merge([
            'customer_id' => $customer->id,
            'service_type' => $serviceType,
            'service_id' => null,
            'status' => $status,
            'amount_minor' => $amountMinor,
            'tax_minor' => 0,
            'discount_minor' => 0,
            'total_minor' => $amountMinor,
            'platform_commission_minor' => $commissionMinor,
            'lawyer_payout_minor' => $amountMinor - $commissionMinor,
            'currency' => 'INR',
            'price_snapshot' => ['service_type' => $serviceType],
            'metadata' => ['demo' => true],
            'paid_at' => $paid ? now()->subDays(3) : null,
            'completed_at' => $status === 'completed' ? now()->subDays(2) : null,
            'cancelled_at' => null,
            'expires_at' => now()->addHours(24),
        ], $extra));
    }

    private function writtenAdvice(
        int $orderSequence,
        int $serviceSequence,
        User $customer,
        ?LawyerProfile $lawyer,
        ServiceFee $fee,
        string $subcategoryName,
        string $subject,
        string $question,
        string $status,
        int $followupLimit,
        array $times = [],
        string $customerName = '',
    ): WrittenAdviceOrder {
        $subcategory = $this->subcategory($subcategoryName);

        $serviceStatus = match ($status) {
            'pending_payment' => 'pending_payment',
            'awaiting_lawyer' => 'paid',
            'assigned', 'in_progress' => 'in_progress',
            'delivered' => 'delivered',
            'completed' => 'completed',
            'refunded' => 'refunded',
            default => 'paid',
        };

        $serviceOrder = $this->serviceOrder($serviceSequence, $customer, 'written_advice', $serviceStatus, 99900, 19900, [
            'paid_at' => $status === 'pending_payment' ? null : now()->subDays(5),
            'completed_at' => $status === 'completed' ? now()->subDays(7) : null,
            'price_snapshot' => [
                'service_type' => 'written_advice',
                'service_fee' => ['id' => $fee->id, 'title' => $fee->title, 'followup_limit' => $followupLimit],
                'response_deadline_hours' => 24,
                'delivery_deadline_hours' => 72,
            ],
        ]);

        $order = WrittenAdviceOrder::query()->updateOrCreate(['public_id' => $this->demoId('ADVICE', $orderSequence)], [
            'service_order_id' => $serviceOrder->id,
            'customer_id' => $customer->id,
            'lawyer_profile_id' => $lawyer?->id,
            'service_fee_id' => $fee->id,
            'category_id' => $subcategory->category_id,
            'subcategory_id' => $subcategory->id,
            'status' => $status,
            'language' => 'en',
            'subject' => $subject,
            'question' => $question,
            'followup_limit' => $followupLimit,
            'followups_used' => $times['followups_used'] ?? 0,
            'deliverable_attachment_id' => null,
            'price_snapshot' => [
                'service_fee_id' => $fee->id,
                'title' => $fee->title,
                'amount_minor' => 99900,
                'tax_minor' => 0,
                'total_minor' => 99900,
                'currency' => 'INR',
                'followup_limit' => $followupLimit,
                'response_deadline_hours' => 24,
                'delivery_deadline_hours' => 72,
            ],
            'metadata' => ['demo' => true, 'customer_name' => $customerName],
            'assigned_at' => $times['assigned_at'] ?? null,
            'response_deadline_at' => $times['response_deadline_at'] ?? null,
            'delivery_deadline_at' => $times['delivery_deadline_at'] ?? null,
            'delivered_at' => $times['delivered_at'] ?? null,
            'completed_at' => $times['completed_at'] ?? null,
            'cancelled_at' => null,
        ]);

        $serviceOrder->update(['service_id' => $order->id]);

        return $order;
    }

    /**
     * @param  array<int, array{0: string, 1: int|null, 2: string, 3: string}>  $messages
     */
    private function writtenAdviceMessages(WrittenAdviceOrder $order, array $messages, CarbonInterface $start): void
    {
        WrittenAdviceMessage::query()->where('written_advice_order_id', $order->id)->forceDelete();

        foreach ($messages as $index => [$senderRole, $senderId, $kind, $body]) {
            $message = WrittenAdviceMessage::query()->create([
                'written_advice_order_id' => $order->id,
                'sender_id' => $senderId,
                'sender_role' => $senderRole,
                'kind' => $kind,
                'body' => $body,
                'is_read' => true,
            ]);

            $this->backdate('written_advice_messages', $message->id, $start->copy()->addMinutes($index * 10), false);
        }
    }

    private function writtenAdviceDeliverableMessage(WrittenAdviceOrder $order, LawyerProfile $lawyer, Attachment $attachment): void
    {
        $message = WrittenAdviceMessage::query()->create([
            'written_advice_order_id' => $order->id,
            'sender_id' => $lawyer->user_id,
            'sender_role' => 'lawyer',
            'kind' => 'deliverable',
            'body' => 'Your written opinion is attached.',
            'attachment_id' => $attachment->id,
            'is_read' => true,
        ]);

        $this->backdate('written_advice_messages', $message->id, now()->subDays(8), false);
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function documentAnalysisResult(
        DocumentAnalysisOrder $order,
        int $sequence,
        array $result,
        CarbonInterface $createdAt,
    ): DocumentAnalysisResult {
        $model = DocumentAnalysisResult::query()->updateOrCreate(['order_id' => $order->id], array_merge([
            'public_id' => $this->demoId('ANALYSISRES', $sequence),
            'classification' => null,
            'parties' => [],
            'dates' => [],
            'clauses' => [],
            'provisions' => [],
            'risks' => [],
            'missing_information' => [],
            'next_steps' => [],
            'language' => 'en',
            'extracted_text_path' => null,
            'advocate_reviewed' => false,
            'advocate_reviewed_by' => null,
            'advocate_reviewed_at' => null,
            'metadata' => ['demo' => true],
        ], $result));

        DB::table('document_analysis_results')->where('id', $model->id)->update([
            'created_at' => $createdAt,
        ]);

        return $model;
    }

    private function draftingVersion(
        DraftingOrder $order,
        int $versionNumber,
        string $authorRole,
        ?int $authorId,
        string $content,
        bool $approved,
        ?int $approvedBy,
        ?CarbonInterface $approvedAt,
    ): DraftingVersion {
        $path = 'demo/drafts/'.$order->public_id.'-v'.$versionNumber.'.txt';
        Storage::disk((string) config('document.disk', 'private'))->put($path, $content);

        return DraftingVersion::query()->updateOrCreate([
            'order_id' => $order->id,
            'version_number' => $versionNumber,
        ], [
            'public_id' => $this->demoId('DRAFTVER', (int) $order->id * 100 + $versionNumber),
            'author_role' => $authorRole,
            'author_id' => $authorId,
            'content_path' => $path,
            'is_approved' => $approved,
            'approved_by' => $approvedBy,
            'approved_at' => $approvedAt,
            'metadata' => ['demo' => true],
        ]);
    }

    /**
     * @param  array<int, array{0: string, 1: string}>  $messages
     */
    private function aiMessages(AiConversation $conversation, array $messages): void
    {
        AiMessage::query()->where('conversation_id', $conversation->id)->delete();

        foreach ($messages as $index => [$role, $body]) {
            $message = AiMessage::query()->create([
                'conversation_id' => $conversation->id,
                'user_id' => $conversation->user_id,
                'role' => $role,
                'body' => $body,
                'sources' => $role === 'assistant' ? [
                    ['title' => 'Negotiable Instruments Act, 1881', 'url' => 'https://www.indiacode.nic.in/'],
                    ['title' => 'Transfer of Property Act, 1882', 'url' => 'https://www.indiacode.nic.in/'],
                ] : [],
                'metadata' => ['demo' => true],
            ]);

            $this->backdate('ai_messages', $message->id, $conversation->created_at->copy()->addMinutes($index * 3), false);
        }
    }

    /**
     * @param  array<int, array{0: string, 1: string, 2: CarbonInterface, 3?: bool}>  $messages
     */
    private function ticketMessages(Ticket $ticket, User $customer, User $staff, array $messages): void
    {
        TicketMessage::query()->where('ticket_id', $ticket->id)->delete();

        foreach ($messages as $index => [$role, $body, $sentAt]) {
            $internal = $messages[$index][3] ?? false;

            TicketMessage::query()->create([
                'ticket_id' => $ticket->id,
                'sender_id' => $role === 'customer' ? $customer->id : $staff->id,
                'body' => $body,
                'is_internal' => $internal,
            ]);

            $this->backdate('ticket_messages', (int) DB::table('ticket_messages')->where('ticket_id', $ticket->id)->latest('id')->value('id'), $sentAt, false);
        }
    }

    private function pendingEarning(
        LawyerProfile $lawyer,
        ?Consultation $consultation,
        int $grossMinor,
        int $daysAgo,
        string $status,
        ?int $serviceOrderId = null,
    ): PendingEarning {
        $commission = intdiv($grossMinor * 20, 100);

        $key = ['lawyer_profile_id' => $lawyer->id];
        if ($consultation !== null) {
            $key['consultation_id'] = $consultation->id;
        } else {
            $key['service_order_id'] = $serviceOrderId;
        }

        return PendingEarning::query()->updateOrCreate($key, [
            'currency' => 'INR',
            'gross_minor' => $grossMinor,
            'commission_minor' => $commission,
            'gateway_fee_minor' => 0,
            'tax_minor' => 0,
            'net_minor' => $grossMinor - $commission,
            'status' => $status,
            'available_at' => now()->subDays($daysAgo)->addDays(7),
        ]);
    }

    private function attachment(
        int $sequence,
        User $uploader,
        string $fileName,
        string $content,
        string $mimeType,
        string $purpose,
    ): Attachment {
        $disk = (string) config('document.disk', 'private');
        $path = 'demo/attachments/'.$fileName;

        Storage::disk($disk)->put($path, $content);

        return Attachment::query()->updateOrCreate(['public_id' => $this->demoId('ATTACH', $sequence)], [
            'attachable_type' => null,
            'attachable_id' => null,
            'purpose' => $purpose,
            'disk_path' => $path,
            'original_file_name' => $fileName,
            'mime_type' => $mimeType,
            'size_bytes' => strlen($content),
            'checksum_sha256' => hash('sha256', $content),
            'scan_status' => 'clean',
            'scanned_at' => now(),
            'uploaded_by' => $uploader->id,
            'is_private' => true,
        ]);
    }

    /**
     * @param  array<string, string>  $attributes
     */
    private function ensureUser(string $email, array $attributes, string $password): User
    {
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $user = new User;
            $user->email = $email;
            $user->password = $password;
        }

        $user->fill($attributes);

        if ($user->email_verified_at === null) {
            $user->email_verified_at = now()->subMonths(3);
        }

        $user->save();

        return $user->fresh();
    }

    private function assignRole(User $user, string $roleName): void
    {
        $role = Role::query()->where('name', $roleName)->firstOrFail();

        DB::table('user_roles')->updateOrInsert(
            ['user_id' => $user->id, 'role_id' => $role->id],
            ['assigned_by' => $this->admin->id, 'assigned_at' => now()],
        );
    }

    private function type(string $code): ConsultationType
    {
        return $this->types[$code] ??= ConsultationType::query()->where('code', $code)->firstOrFail();
    }

    private function subcategory(string $name): ExpertiseSubcategory
    {
        return $this->subcategories[$name] ??= ExpertiseSubcategory::query()->where('name', $name)->firstOrFail();
    }

    private function city(string $name): City
    {
        return City::query()->where('name', $name)->firstOrFail();
    }

    private function demoId(string $prefix, int $sequence): string
    {
        $prefix = strtoupper(substr((string) preg_replace('/[^A-Za-z0-9]/', '', $prefix), 0, 8));

        return str_pad($prefix, 8, '0').str_pad((string) $sequence, 18, '0', STR_PAD_LEFT);
    }

    private function backdate(string $table, int $id, CarbonInterface $at, bool $withUpdatedAt = true): void
    {
        $values = ['created_at' => $at];

        if ($withUpdatedAt) {
            $values['updated_at'] = $at;
        }

        DB::table($table)->where('id', $id)->update($values);
    }

    private function opinionText(): string
    {
        return <<<'TEXT'
WRITTEN LEGAL OPINION (DEMO)
Subject: Termination of employment and payment in lieu of notice

1. The termination clause allows the employer to terminate with one month's salary in lieu of the three-month notice period. A clause of this kind is generally enforceable where it applies equally to both parties and is clearly drafted.

2. The employer's reliance on "restructuring" does not by itself make the termination unlawful. However, the selection process and any inconsistent treatment of similarly placed employees may support a challenge.

3. Immediate steps:
   - Preserve the appointment letter, termination letter, salary slips and performance records.
   - Request the detailed reason for selection and the restructuring records.
   - Do not sign a full and final settlement without legal review.

4. A negotiated settlement in the range of two to three months' pay is realistic. If the employer refuses, a labour court claim may be considered depending on the applicable state legislation.

This is a demonstration document created for the local demo database. It is not legal advice.
TEXT;
    }

    private function rentalAgreementText(): string
    {
        return <<<'TEXT'
RESIDENTIAL RENTAL AGREEMENT (DEMO)

Landlord: Demo Customer
Tenant: Nikhil Deshpande
Property: Flat 402, Sea Breeze Apartments, Bandra West, Mumbai

Term: 1 April 2025 to 28 February 2026
Rent: Rs 52,000 per month, payable by the fifth day of each month
Security deposit: Rs 1,56,000, refundable within 30 days of vacating
Subletting: The tenant shall not sublet any part of the premises without the landlord's written consent.

This is a demonstration document created for the local demo database.
TEXT;
    }

    private function employmentContractText(): string
    {
        return <<<'TEXT'
EMPLOYMENT CONTRACT (DEMO)

Employee: Priya Sharma
Employer: Northstar Analytics Pvt Ltd
Joining date: 16 June 2025
Probation: Six months
Notice period: Three months during probation
Non-compete: Twelve months, limited to named competitors
Arbitration: Seat at Bengaluru

This is a demonstration document created for the local demo database.
TEXT;
    }

    private function loanAgreementText(): string
    {
        return <<<'TEXT'
UNSECURED LOAN AGREEMENT (DEMO)

Borrower: Rahul Verma
Lender: Poonam Verma
Principal: Rs 8,00,000
Interest: 12% per annum, simple
Loan date: 10 February 2025
Repayment due: 9 February 2026
Prepayment: No penalty after six months
Disputes: Delhi courts

This is a demonstration document created for the local demo database.
TEXT;
    }

    private function draftText(string $title): string
    {
        return $title."\n\n".str_repeat('This is a demonstration draft prepared for the local demo database. ', 6)."\n";
    }
}
