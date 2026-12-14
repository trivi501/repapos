<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Correo con el enlace para poner una contraseña nueva (abre la pantalla de Angular). */
class RestablecerContrasena extends Notification
{
    public function __construct(public string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $producto = config('venta.producto', 'RepaPOS');
        $url = rtrim(config('app.frontend_url'), '/').'/restablecer/'.$this->token
            .'?email='.urlencode($notifiable->getEmailForPasswordReset());
        $minutos = config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

        return (new MailMessage)
            ->subject("Restablece tu contraseña de {$producto}")
            ->view(
                ['html' => 'mail.restablecer', 'text' => 'mail.restablecer-texto'],
                ['nombre' => $notifiable->name, 'url' => $url, 'minutos' => $minutos, 'producto' => $producto],
            );
    }
}
