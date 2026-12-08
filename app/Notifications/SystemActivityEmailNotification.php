<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Comunica una actividad administrativa por correo utilizando la identidad del cliente configurado. */
class SystemActivityEmailNotification extends Notification
{
    use Queueable;

    /**
     * Conserva el título usado como asunto y el mensaje que recibirá el destinatario; no envía correo al construirla.
     */
    public function __construct(
        public readonly string $title,
        public readonly string $message,
    ) {}

    /**
     * Selecciona los canales por los que se enviará la notificación del sistema.
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Construye el contenido de correo de la notificación administrativa.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title.' | '.config('cliente.nombre'))
            ->greeting('Hola '.$notifiable->name)
            ->line($this->message)
            ->line('Este correo fue generado automáticamente por '.config('cliente.sistema').'.');
    }
}
