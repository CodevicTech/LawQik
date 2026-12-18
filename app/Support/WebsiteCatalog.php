<?php

declare(strict_types=1);

namespace App\Support;

final class WebsiteCatalog
{
    public const GROUPS = [
        'Consult a lawyer' => [
            'chat' => ['Chat with a lawyer', 'Start a private text consultation with an advocate.'],
            'session' => ['Book a fixed session', 'Choose an advocate, appointment time, and chat duration.'],
            'voice' => ['Audio consultation', 'Available in the LawQik app.'],
            'video' => ['Video consultation', 'Available in the LawQik app.'],
            'advice' => ['Written advice', 'Get a private written response from an advocate.'],
        ],
        'Documents and drafting' => [
            'document-support' => ['Document support', 'Discuss a document with an advocate in chat.'],
            'analysis' => ['AI document analysis', 'Upload a document and receive an analysis report.'],
            'review' => ['Expert document review', 'Request advocate review of your uploaded document.'],
            'drafting' => ['Draft a document', 'Order an advocate-drafted document.'],
            'court-orders' => ['Court order explanations', 'Discuss a court order with an advocate.'],
            'rti' => ['RTI drafting', 'Get help preparing a Right to Information request.'],
            'legal-notice' => ['Legal notice', 'Request help preparing a notice.'],
        ],
        'Property and business' => [
            'property-title' => ['Property title review', 'Discuss ownership and title documents.'],
            'sale-deed' => ['Sale deed review', 'Get help reviewing a sale deed.'],
            'rental' => ['Rental agreement', 'Ask about drafting or reviewing a rental agreement.'],
            'startup' => ['Startup advice', 'Discuss legal questions for a new business.'],
            'registration' => ['Company registration advice', 'Discuss your registration options with an advocate.'],
            'contract' => ['Contract review', 'Discuss the terms of a contract.'],
            'traffic' => ['Traffic challan review', 'Discuss a traffic challan with an advocate.'],
        ],
        'Free help and orders' => [
            'ai' => ['Free AI chat', 'Ask the AI Legal Assistant using your available free questions or credits.'],
            'credits' => ['AI credits', 'View your allowance or purchase additional credits.'],
            'orders' => ['My consultations and orders', 'Track services, open chats and retrieve deliverables.'],
        ],
    ];

    public static function all(): array
    {
        return array_merge(...array_values(self::GROUPS));
    }

    public static function flow(string $service): string
    {
        return match ($service) {
            'session', 'advice', 'analysis', 'review', 'drafting', 'ai', 'credits', 'orders' => $service,
            default => 'chat',
        };
    }
}
