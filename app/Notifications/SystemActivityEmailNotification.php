<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Componente SystemActivityEmailNotification del módulo Notifications: encapsula su responsabilidad dentro de la aplicación. */
class SystemActivityEmailNotification extends Notification
{
    use Queueable;

    /**
     * Recibe las dependencias del contenedor; no consulta ni modifica la competencia al construir el servicio.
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
