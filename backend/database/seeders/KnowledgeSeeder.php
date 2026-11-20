<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class KnowledgeSeeder extends Seeder
{
    public function run(): void
    {
        $articles = [];
        foreach (DB::table('plans')->where('status', 'active')->orderBy('display_order')->get() as $p) {
            $articles[] = ['plan', "Plan: {$p->name}", "{$p->description}. Monthly: ₱".number_format($p->monthly_amount, 2)
                ." for {$p->duration_months} months (total ₱".number_format($p->monthly_amount * $p->duration_months, 2).'). Burial assistance: ₱'
                .number_format($p->burial_assistance_min, 2).' to ₱'.number_format($p->burial_assistance_max, 2).'.'
                .($p->is_customizable ? ' The monthly amount can be customized.' : '').($p->is_senior_promo ? ' Senior promo plan.' : '')];
        }
        $types = DB::table('assistance_types')->where('is_active', 1)->orderBy('display_order')->get()
            ->map(fn ($t) => "- {$t->name} (code {$t->code}): ₱".number_format($t->default_amount, 2).", {$t->per_year_limit} per year"
                .($t->requires_attachment ? ', needs a supporting document (receipt, medical record)' : ''))->implode("\n");
        $articles = array_merge($articles, [
            ['policy', 'Late-payment penalty rule', 'A penalty of ₱100 is added for every full 3 months of delay (3-5 months overdue = ₱100, 6-8 = ₱200, 9-11 = ₱300, and so on). After 3 months overdue the account may become INACTIVE. To become ACTIVE again, the member must pay the full penalty AND every overdue month. The balance shown already includes unpaid penalties.'],
            ['policy', 'Assistance benefits for active members', "Active members may request these benefits once per year each:\n{$types}\nRequests are reviewed by the branch manager and released by the administrator. Birthday gift can only be claimed during the member's birthday month."],
            ['service', 'Claim checklist when a member passes away', 'Bring or prepare: (1) death certificate or certificate of death from the hospital/municipal health office, (2) the plan certificate or membership number, (3) valid ID of the claimant/beneficiary, (4) proof of relationship (birth or marriage certificate). Call the branch hotline right away so staff can schedule the funeral service and assign a driver. The plan must be active or fully paid.'],
            ['faq', 'How to pay', 'Members can pay (a) in cash to their field agent, who gives a receipt and remits to the branch; (b) in cash at the branch office; or (c) by GCash, PayMaya or bank transfer and upload the proof for verification. Payments made by GCash, PayMaya or bank transfer are marked "awaiting verification" until the administrator confirms them.'],
            ['faq', 'Plan transfer', 'A member may transfer the plan to a family member. Submit the request in the member portal (Transfer Plan) with the new holder\'s details. The transfer takes effect after administrator approval.'],
            ['faq', 'Due-date reminders', 'The system sends a reminder a few days before every due date. Members can also ask Samaritan AI to set an extra reminder on a chosen date (needs admin approval).'],
            ['faq', 'Plan certificate', 'Each member can download a digital plan certificate with a QR code. Anyone can scan the QR code to check that the certificate is genuine.'],
            ['service', 'Talking to a person', 'For urgent concerns, a death in the family, or anything the AI cannot answer, members should call the Samaritan hotline or visit their branch office during office hours (Monday to Saturday, 8:00 AM to 5:00 PM).'],
        ]);
        foreach ($articles as [$cat, $title, $body]) {
            DB::table('ai_knowledge_articles')->updateOrInsert(['title' => $title],
                ['category' => $cat, 'body' => $body, 'is_public' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}
