<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Dispositivo/navegador suscrito a notificaciones push (Web Push). */
class PushSuscripcion extends Model
{
    protected $table = 'push_suscripciones';

    protected $fillable = ['usuario_id', 'endpoint', 'endpoint_hash', 'p256dh', 'auth', 'user_agent'];

    // El endpoint funciona como credencial de entrega: nunca se expone en respuestas.
    protected $hidden = ['endpoint', 'endpoint_hash', 'p256dh', 'auth'];

    public static function hashDe(string $endpoint): string
    {
        return hash('sha256', $endpoint);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }
}
