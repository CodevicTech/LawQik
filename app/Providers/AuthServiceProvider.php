<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Attachment;
use App\Models\Consultation;
use App\Models\CustomerProfile;
use App\Models\LawyerProfile;
use App\Models\Payment;
use App\Models\PayoutAccount;
use App\Models\ServiceOrder;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WrittenAdviceOrder;
use App\Policies\ConsultationPolicy;
use App\Policies\CustomerProfilePolicy;
use App\Policies\DocumentPolicy;
use App\Policies\LawyerProfilePolicy;
use App\Policies\PaymentPolicy;
use App\Policies\PayoutAccountPolicy;
use App\Policies\ServiceOrderPolicy;
use App\Policies\TicketPolicy;
use App\Policies\WrittenAdviceOrderPolicy;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * @var array<class-string, class-string>
     */
    protected $policies = [
        CustomerProfile::class => CustomerProfilePolicy::class,
        LawyerProfile::class => LawyerProfilePolicy::class,
        Attachment::class => DocumentPolicy::class,
        Consultation::class => ConsultationPolicy::class,
        Payment::class => PaymentPolicy::class,
        PayoutAccount::class => PayoutAccountPolicy::class,
        ServiceOrder::class => ServiceOrderPolicy::class,
        Ticket::class => TicketPolicy::class,
        WrittenAdviceOrder::class => WrittenAdviceOrderPolicy::class,
    ];

    public function boot(): void
    {
        $this->registerPolicies();

        Gate::before(fn (User $user, string $ability): ?bool => $user->hasRole('admin') ? true : null);
    }
}
