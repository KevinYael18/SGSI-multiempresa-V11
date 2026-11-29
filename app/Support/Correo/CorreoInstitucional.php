<?php

declare(strict_types=1);

namespace App\Support\Correo;

use App\Models\Organizacion;
use App\Services\Marca\MarcaService;
use App\Support\ContextoOrganizacion;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Correo institucional ÚNICO de todo el SGSI (avisos, invitaciones, cuentas,
 * seguridad…), con la identidad de la organización que lo envía: logotipo (CID),
 * colores, nombre, sistema, sitio web, pie y aviso de confidencialidad.
 *
 * La organización se fija al crear el correo (contexto actual o la indicada) y
 * la marca se resuelve DENTRO de ella al armarlo, aunque el envío sea en cola.
 *
 *   CorreoInstitucional::nuevo()->asunto('…')->categoria('…')->titulo('…')
 *       ->saludo($nombre)->parrafo('…')->boton('…', $url)->mail();
 */
final class CorreoInstitucional
{
    private ?int $organizacionId;
    private string $asunto = '';
    private string $categoria = '';
    private string $titulo = '';
    private string $previa = '';
    private ?string $saludo = null;
    /** @var list<string> */
    private array $parrafos = [];
    private ?array $boton = null;
    /** @var array<string, string> */
    private array $datos = [];
    private string $nota = '';
    private ?array $aviso = null;
    private string $confidencialidad = 'Este mensaje y su contenido son confidenciales y están dirigidos exclusivamente a su destinatario. Si lo recibiste por error, elimínalo y no compartas su contenido ni sus enlaces.';
    /** @var list<string> */
    private array $notasFinales = [];

    private function __construct(?Organizacion $organizacion)
    {
        $this->organizacionId = $organizacion?->id ?? app(ContextoOrganizacion::class)->organizacion()?->id;
    }

    public static function nuevo(?Organizacion $organizacion = null): self
    {
        return new self($organizacion);
    }

    public function asunto(string $asunto): self
    {
        $this->asunto = $asunto;
        return $this;
    }

    /** Antetítulo de la banda de color (p. ej. «Seguridad de tu cuenta»). */
    public function categoria(string $texto): self
    {
        $this->categoria = $texto;
        return $this;
    }

    public function titulo(string $texto): self
    {
        $this->titulo = $texto;
        return $this;
    }

    /** Texto de vista previa en la bandeja de entrada. */
    public function previa(string $texto): self
    {
        $this->previa = $texto;
        return $this;
    }

    /** «Hola, {primer nombre}.» (sin nombre: «Hola.»). */
    public function saludo(?string $nombre): self
    {
        $primero = trim(explode(' ', trim((string) $nombre))[0] ?? '');
        $this->saludo = 'Hola' . ($primero !== '' ? ", {$primero}" : '') . '.';

        return $this;
    }

    /** Párrafo de texto; **así** se resalta en negritas (el resto se escapa). */
    public function parrafo(string $texto): self
    {
        $this->parrafos[] = $texto;
        return $this;
    }

    public function boton(string $texto, string $url): self
    {
        $this->boton = ['texto' => $texto, 'url' => $url];
        return $this;
    }

    /** Recuadro de datos clave (etiqueta => valor). */
    public function dato(string $etiqueta, string $valor): self
    {
        $this->datos[$etiqueta] = $valor;
        return $this;
    }

    /** Texto pequeño bajo los datos. */
    public function nota(string $texto): self
    {
        $this->nota = $texto;
        return $this;
    }

    /** Aviso destacado: tono advertencia | peligro | info. */
    public function aviso(string $titulo, array $lineas, string $tono = 'advertencia'): self
    {
        $this->aviso = ['titulo' => $titulo, 'lineas' => $lineas, 'tono' => $tono];

        return $this;
    }

    public function notaFinal(string $texto): self
    {
        $this->notasFinales[] = $texto;
        return $this;
    }

    public function confidencialidad(string $texto): self
    {
        $this->confidencialidad = $texto;
        return $this;
    }

    public function mail(): MailMessage
    {
        $contexto = app(ContextoOrganizacion::class);
        $organizacion = $this->organizacionId ? Organizacion::query()->find($this->organizacionId) : null;
        $marca = $organizacion !== null
            ? $contexto->ejecutarEn($organizacion, fn () => app(MarcaService::class)->paraCorreo())
            : app(MarcaService::class)->paraCorreo();

        $datos = [
            'marca' => $marca, 'categoria' => $this->categoria, 'titulo' => $this->titulo, 'previa' => $this->previa ?: $this->titulo,
            'saludo' => $this->saludo, 'parrafos' => $this->parrafos, 'boton' => $this->boton, 'datos' => $this->datos,
            'nota' => $this->nota, 'aviso' => $this->aviso, 'notasFinales' => $this->notasFinales,
            'confidencialidad' => $this->confidencialidad, 'asunto' => $this->asunto,
        ];
        $mail = (new MailMessage())
            ->subject($this->asunto)
            ->view(['html' => 'emails.institucional', 'text' => 'emails.institucional-texto'], $datos);
        if ($this->boton !== null) {
            // Útil para pruebas e integraciones (MailMessage::actionUrl).
            $mail->actionText = $this->boton['texto'];
            $mail->actionUrl = $this->boton['url'];
        }

        return $mail;
    }

    /** **negritas** → <strong>; todo lo demás escapado. */
    public static function enriquecer(string $texto, string $color): string
    {
        $seguro = e($texto);

        return (string) preg_replace('/\*\*(.+?)\*\*/u', '<strong style="color:' . e($color) . ';">$1</strong>', $seguro);
    }

    /** Enlace a una pantalla del SGSI por el PORTAL de la organización (abre su sesión). */
    public static function enlace(string $ruta, ?Organizacion $organizacion = null): string
    {
        $base = rtrim((string) config('app.url'), '/');
        $organizacion ??= app(ContextoOrganizacion::class)->organizacion();
        if ($organizacion === null) {
            return $base . $ruta;
        }

        return $base . '/acceso/' . rawurlencode($organizacion->slug) . '?redirect=' . rawurlencode($ruta);
    }
}
