<?php

namespace App\Services;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Dompdf\Dompdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CertificateService
{
    public static function issue(int $memberId, ?int $by = null): ?object
    {
        return DB::transaction(function () use ($memberId, $by) {
            $m = DB::table('members')->where('id', $memberId)->lockForUpdate()->first();
            if (! $m || $m->status !== 'fully_paid' || (float) $m->balance > 0.009) {
                return null;
            }
            $c = DB::table('certificates')->where('member_id', $memberId)->first();
            if (! $c) {
                DB::table('certificates')->insert(['member_id' => $memberId, 'certificate_no' => 'CERT-'.now()->year.'-'.str_pad((string) $memberId, 5, '0', STR_PAD_LEFT).'-'.strtoupper(bin2hex(random_bytes(3))),
                    'token' => bin2hex(random_bytes(32)), 'issued_by' => $by, 'issued_at' => now()]);
                $c = DB::table('certificates')->where('member_id', $memberId)->first();
            }
            if (! $c->pdf_path || ! Storage::disk('local')->exists($c->pdf_path)) {
                $person = DB::table('users')->where('id', $m->user_id)->first();
                $plan = DB::table('plans')->where('id', $m->plan_id)->first();
                $branch = DB::table('branches')->where('id', $m->branch_id)->value('name');
                $url = rtrim(config('app.frontend_url', 'http://localhost:3000'), '/').'/verify/'.$c->token;
                $svg = (new Writer(new ImageRenderer(new RendererStyle(180), new SvgImageBackEnd)))->writeString($url);
                $qr = 'data:image/svg+xml;base64,'.base64_encode($svg);
                $escape = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
                $pdf = new Dompdf(['isRemoteEnabled' => false]);
                $pdf->loadHtml('<!DOCTYPE html><html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans;text-align:center;padding:40px;color:#17283c}section{border:4px double #997540;padding:30px}h1{font-size:26px}p{line-height:1.7}</style></head><body><section><h2>Samaritan Funeral Services</h2><h1>Certificate of Full Payment</h1><p>This certifies that</p><h2>'.$escape($person->full_name).'</h2><p>has fully paid the '.$escape($plan->name).' memorial plan<br>Membership '.$escape($m->membership_number).'<br>'.$escape($branch).'</p><p>Certificate '.$escape($c->certificate_no).'<br>Issued '.$escape($c->issued_at).'</p><img width="150" height="150" src="'.$qr.'"><p>Scan to verify the current certificate record.</p></section></body></html>');
                $pdf->setPaper('letter');
                $pdf->render();
                $bytes = $pdf->output();
                $path = 'certificates/'.$c->id.'.pdf';
                Storage::disk('local')->put($path, $bytes);
                DB::table('certificates')->where('id', $c->id)->update(['pdf_path' => $path, 'document_hash' => hash('sha256', $bytes)]);
                Audit::log(null, 'certificate_generated', 'certificates', $c->id, null, ['member_id' => $memberId]);
            }

            return DB::table('certificates')->where('id', $c->id)->first();
        });
    }
}
