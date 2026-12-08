<?php

namespace App\Mail;

use App\Helpers\FabPath;
use App\Models\Membership;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

/** Prepara el correo de renovación de membresías con su comprobante PDF adjunto. */
class MembershipRenewalConfirmation extends Mailable
{
    use Queueable, SerializesModels;

    /** Datos de presentación preparados para generar el documento PDF. */
    private string $pdfData;

    /**
     * Carga los datos de disciplina, jugadores y clubes y genera una instantánea PDF del comprobante.
     * @param Membership $membership Arancel y período al que corresponden las renovaciones.
     * @param Collection $renewals Renovaciones de jugadores incluidas en el comprobante.
     * @param User $generatedBy Usuario responsable de emitir el documento.
     */
    public function __construct(
        public Membership $membership,
        public Collection $renewals,
        public User $generatedBy,
    ) {
        $this->membership->loadMissing('discipline');
        $this->renewals->each->loadMissing(['player', 'club']);

        $this->pdfData = Pdf::loadView('pdf.membership-renewal', $this->viewData())
            ->setPaper('a4', 'portrait')
            ->output();
    }

    /**
     * Configura el asunto y remitente del mensaje de correo.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Comprobante de membresías '.$this->membership->year.' - '.$this->membership->discipline?->name,
        );
    }

    /**
     * Selecciona la plantilla y los datos del cuerpo del mensaje de correo.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.membership-renewal',
            with: $this->viewData(),
        );
    }

    /**
     * Define los documentos que se adjuntan al mensaje de correo.
     */
    public function attachments(): array
    {
        return [
            Attachment::fromData(
                fn (): string => $this->pdfData,
                'comprobante-membresias-'.$this->membership->year.'.pdf',
            )->withMime('application/pdf'),
        ];
    }

    /**
     * Prepara las clasificaciones, etiquetas y puntajes visibles del canal usando servicios de dominio.
     */
    private function viewData(): array
    {
        return [
            'membership' => $this->membership,
            'renewals' => $this->renewals,
            'generatedBy' => $this->generatedBy,
            'generatedAt' => now(),
            'logo' => is_file(FabPath::logo()) ? FabPath::logo() : null,
            'footerImage' => is_file(FabPath::footer()) ? FabPath::footer() : null,
            'systemName' => config('cliente.sistema'),
            'systemVersion' => config('app.version'),
        ];
    }
}
