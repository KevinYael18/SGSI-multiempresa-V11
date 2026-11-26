<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Multiempresa · F1 · MT-04 (diseño §11.1, ADR-02, ADR-24, ADR-25).
 *
 * Crea `organizacion_membresias` y una membresía por cada usuario existente en
 * la organización actual (UPTex), incluidos los suspendidos y los que tienen
 * borrado lógico. No modifica `usuarios` ni `roles`.
 *
 * - `rol_id`: FK SIMPLE a roles(id) RESTRICT (P-8 / ADR-24). En la F2, MT-03B
 *   la convierte en FK compuesta (organizacion_id, rol_id) cuando los roles ya
 *   pertenezcan a una organización. Durante la F1 `usuarios.rol_id` sigue
 *   autorizando y se sincroniza con esta tabla (App\Models\Usuario).
 * - Referencias a personas: RESTRICT, nunca SET NULL ni CASCADE (ADR-25).
 * - UNIQUE(organizacion_id, usuario_id): una membresía por persona y organización.
 *   UNIQUE(organizacion_id, id): destino de FK compuestas de tablas hijas.
 *
 * El backfill se verifica (9 = 9 en UPTex) y, si algo no cuadra, se revierte
 * por completo: la tabla se elimina y la migración queda sin registrar.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('organizacion_membresias', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organizacion_id')->constrained('organizaciones')->restrictOnDelete();
            $table->foreignId('usuario_id')->constrained('usuarios')->restrictOnDelete();
            $table->foreignId('rol_id')->constrained('roles')->restrictOnDelete();
            $table->string('estado', 20)->default('activa');
            $table->timestamp('invitada_en')->nullable();
            $table->foreignId('invitada_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->timestamp('activada_en')->nullable();
            $table->timestamp('suspendida_en')->nullable();
            $table->foreignId('suspendida_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->timestamp('revocada_en')->nullable();
            $table->foreignId('revocada_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->string('motivo', 500)->nullable();
            $table->timestamp('ultimo_acceso_en')->nullable();
            $table->unsignedInteger('version_acceso')->default(1);
            $table->timestamps();

            $table->unique(['organizacion_id', 'usuario_id'], 'membresias_org_usuario_unique');
            $table->unique(['organizacion_id', 'id'], 'membresias_org_id_unique');
            $table->index(['usuario_id', 'estado'], 'membresias_usuario_estado_index');
        });

        try {
            $this->asignarUsuariosExistentes();
        } catch (\Throwable $e) {
            Schema::dropIfExists('organizacion_membresias');
            throw $e;
        }
    }

    private function asignarUsuariosExistentes(): void
    {
        $usuarios = DB::table('usuarios')->orderBy('id')->get(['id', 'rol_id', 'estado', 'suspendido_at', 'suspendido_por', 'motivo_suspension', 'created_at']);
        if ($usuarios->isEmpty()) {
            return; // instalación nueva o BD de pruebas: nada que asignar
        }

        $organizaciones = DB::table('organizaciones')->pluck('id');
        if ($organizaciones->count() !== 1) {
            throw new RuntimeException("MT-04 abortada: se esperaba exactamente 1 organización y hay {$organizaciones->count()}.");
        }
        $organizacionId = (int) $organizaciones->first();

        DB::transaction(function () use ($usuarios, $organizacionId) {
            $ahora = now();
            foreach ($usuarios->chunk(500) as $lote) {
                DB::table('organizacion_membresias')->insert($lote->map(function ($u) use ($organizacionId, $ahora) {
                    $suspendida = $u->estado === 'suspendido';

                    return [
                        'uuid' => (string) Str::uuid(),
                        'organizacion_id' => $organizacionId,
                        'usuario_id' => $u->id,
                        'rol_id' => $u->rol_id,
                        'estado' => $suspendida ? 'suspendida' : 'activa',
                        'activada_en' => $u->created_at ?? $ahora,
                        'suspendida_en' => $suspendida ? $u->suspendido_at : null,
                        'suspendida_por' => $suspendida ? $u->suspendido_por : null,
                        'motivo' => $suspendida ? $u->motivo_suspension : null,
                        'version_acceso' => 1,
                        'created_at' => $ahora,
                        'updated_at' => $ahora,
                    ];
                })->all());
            }

            // Verificación del invariante de la F1 (diseño §20, criterios de bloqueo).
            $total = DB::table('organizacion_membresias')->count();
            $desincronizadas = DB::table('organizacion_membresias as m')
                ->join('usuarios as u', 'u.id', '=', 'm.usuario_id')
                ->where(fn ($q) => $q->whereColumn('m.rol_id', '<>', 'u.rol_id')
                    ->orWhereRaw("(u.estado = 'suspendido') <> (m.estado = 'suspendida')"))
                ->count();
            if ($total !== $usuarios->count() || $desincronizadas !== 0) {
                throw new RuntimeException("MT-04 abortada: {$total} membresías para {$usuarios->count()} usuarios; {$desincronizadas} desincronizadas.");
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organizacion_membresias');
    }
};
