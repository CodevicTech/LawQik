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

    public static function guide(string $service): array
    {
        return match ($service) {
            'chat' => ['Talk through a specific issue in writing.', 'Bring a short timeline, any deadlines, and what you want to ask.', 'Choose your practice area and session length. Return to My orders to find the saved discussion.'],
            'session' => ['Set aside a time to discuss your issue with an advocate.', 'Review the advocate’s practice areas and prepare the questions you want to cover.', 'Choose an advocate, duration, and an available time before confirming.'],
            'voice' => ['Talk through background and questions over an audio call.', 'Have key dates and relevant documents nearby.', 'Open the LawQik app, choose an advocate who offers audio, and check the available session options.'],
            'video' => ['Speak face to face when a conversation would help you explain the situation.', 'Have your notes ready and join from a place where you can speak privately.', 'Open the LawQik app and choose an advocate with video consultations enabled.'],
            'advice' => ['Get a private written response you can refer back to.', 'Explain the situation, the relevant dates, and the specific question you want addressed.', 'Choose a topic and submit your request. Read the reply and follow-ups in My orders.'],
            'document-support' => ['Discuss a document and clarify what you want reviewed.', 'Bring the current version and identify the clauses, pages, or wording you want to discuss.', 'Choose the relevant practice area and share the file in the consultation discussion.'],
            'analysis' => ['Get an AI-generated first pass through a document.', 'Upload a readable PDF or image and select your language.', 'Review the report in your order. For advice on what to do next, open an expert review.'],
            'review' => ['Ask an advocate to review an agreement, notice, or other document.', 'Upload the current version. Have related documents and specific questions ready.', 'Review the quote before booking. Open your order to respond to file requests and see the completed review.'],
            'drafting' => ['Request a draft for a specific purpose.', 'Prepare the names or roles of the parties, the important dates, and the terms the draft should cover.', 'Choose a document type, share the brief, and check My orders for updates and the draft.'],
            'court-orders' => ['Discuss the wording and next steps raised by a court order.', 'Bring the full order, its date, and the paragraphs you want to understand.', 'Start a consultation and share the order in the private discussion.'],
            'rti' => ['Discuss what information you need and how to describe the request.', 'Prepare the name of the public authority, the records you are seeking, and any reference numbers.', 'Use the consultation to discuss your brief. For a written draft, check the available document types under Draft a document.'],
            'legal-notice' => ['Discuss a notice you received or one you want to prepare.', 'Gather the relevant agreement, correspondence, dates, and the outcome you are seeking.', 'Start a consultation to review the facts or explore Draft a document for a drafting request.'],
            'property-title' => ['Discuss ownership records and identify what needs review.', 'Collect the title documents you have, any earlier deeds, and the details of the property.', 'Share the documents in the discussion and ask the advocate which records are needed next.'],
            'sale-deed' => ['Review the terms and details of a proposed or signed sale deed.', 'Bring the deed, payment schedule, property details, and the clauses you want checked.', 'Open a consultation to discuss the deed or use Expert document review for a written review request.'],
            'rental' => ['Discuss a lease or rental agreement before signing, renewing, or raising a concern.', 'Bring the agreement and note your questions about rent, deposit, notice, repairs, or renewal.', 'Choose a consultation for a conversation or submit the agreement for expert review.'],
            'startup' => ['Discuss the legal questions that come up while setting up or running a business.', 'List your business activities, ownership structure, and any agreements you already have.', 'Choose a practice area and describe the next decision you want help with.'],
            'registration' => ['Discuss the registration options relevant to your business.', 'Bring a brief description of the business, the founders, and the state where you plan to operate.', 'Use the consultation to clarify options, paperwork, and the next steps for your situation.'],
            'contract' => ['Discuss obligations, payment terms, and unclear wording in an agreement.', 'Share the current version and pinpoint the terms that matter to you.', 'Choose an expert document review for a saved summary or a chat for a conversation.'],
            'traffic' => ['Discuss the details shown on a traffic challan.', 'Have the challan reference, issue date, and any supporting images or correspondence ready.', 'Start a consultation and share the relevant document in the discussion.'],
            'ai' => ['Use the AI assistant to organize a question or identify topics to discuss.', 'Describe the issue in general terms and leave out personal identifiers or sensitive documents.', 'Your remaining free questions and available credits are shown when you sign in.'],
            'credits' => ['Check your AI question allowance and available credit packages.', 'Sign in with the account you use for the AI assistant.', 'Choose a package to see the price and credit quantity before checkout.'],
            'orders' => ['Find your consultations, document services, and associated payments.', 'Use the same account you used to book the service.', 'Open an order to see its progress, discussion, and available files.'],
            default => [],
        };
    }
}
