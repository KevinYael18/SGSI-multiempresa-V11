/** Centro de Control: textos y formatos compartidos por sus pantallas. */
export const ESTADOS_ORG = {
    activa: ['Activa', 'exito'],
    en_configuracion: ['En configuración', 'signal'],
    suspendida: ['Suspendida', 'advertencia'],
    desactivada: ['Desactivada', 'riesgo'],
    en_baja: ['En baja', 'riesgo'],
};
export const tonoEstado = (e) => ESTADOS_ORG[e]?.[1] ?? 'neutral';
export const etiquetaEstado = (e) => ESTADOS_ORG[e]?.[0] ?? e;

export const EVENTOS = {
    organizacion_creada: 'Organización creada',
    organizacion_activa: 'Organización activada',
    organizacion_suspendida: 'Organización suspendida',
    organizacion_desactivada: 'Organización desactivada',
    portal_cambiado: 'Dirección de acceso cambiada',
    primer_administrador_invitado: 'Invitación enviada',
    invitacion_aceptada: 'Invitación aceptada',
    invitacion_cancelada: 'Invitación cancelada',
    modulo_activado: 'Módulo activado',
    modulo_desactivado: 'Módulo desactivado',
    app_android_publicada: 'App Android publicada',
    operador_creado: 'Operador creado',
    operador_habilitado: 'Operador habilitado',
    operador_deshabilitado: 'Operador deshabilitado',
    operador_permisos_cambiados: 'Permisos de operador modificados',
    operador_acceso_reenviado: 'Acceso de operador reenviado',
    soporte_solicitado: 'Soporte solicitado',
    soporte_aprobado: 'Soporte aprobado',
    soporte_rechazado: 'Soporte rechazado',
    soporte_iniciado: 'Soporte iniciado',
    soporte_finalizado: 'Soporte finalizado',
    soporte_revocado: 'Soporte revocado',
    soporte_caducado: 'Soporte caducado',
};
export const etiquetaEvento = (e, accion = '') => EVENTOS[e] ?? (e ? e.replaceAll('_', ' ') : accion);

export const ESTADOS_SOPORTE = {
    solicitado: ['Solicitado', 'signal'], aprobado: ['Aprobado', 'exito'], activo: ['En curso', 'riesgo'],
    finalizado: ['Finalizado', 'neutral'], rechazado: ['Rechazado', 'neutral'], revocado: ['Revocado', 'neutral'], caducado: ['Caducado', 'neutral'],
};
export const ESTADOS_INVITACION = {
    pendiente: ['Pendiente', 'signal'], aceptada: ['Aceptada', 'exito'], cancelada: ['Cancelada', 'neutral'], vencida: ['Vencida', 'advertencia'],
};

export const fecha = (iso) => (iso ? new Date(iso).toLocaleString('es-MX', { dateStyle: 'medium', timeStyle: 'short' }) : '—');
export const fechaCorta = (iso) => (iso ? new Date(iso).toLocaleDateString('es-MX', { dateStyle: 'medium' }) : '—');
export function haceCuanto(iso) {
    if (!iso) return '—';
    const s = Math.round((Date.now() - new Date(iso).getTime()) / 1000);
    if (s < 60) return 'hace un momento';
    const m = Math.round(s / 60);
    if (m < 60) return `hace ${m} min`;
    const h = Math.round(m / 60);
    if (h < 24) return `hace ${h} h`;
    const d = Math.round(h / 24);
    return d < 30 ? `hace ${d} día${d === 1 ? '' : 's'}` : fechaCorta(iso);
}
export function formatear(clave, valor) {
    const n = Number(valor ?? 0);
    if (clave !== 'bytes') return n.toLocaleString('es-MX');
    if (n < 1024) return `${n} B`;
    if (n < 1048576) return `${(n / 1024).toFixed(1)} KB`;
    return n < 1073741824 ? `${(n / 1048576).toFixed(1)} MB` : `${(n / 1073741824).toFixed(2)} GB`;
}
// api/http.js ya normaliza el error: { status, code, message, details }.
export const errorDe = (e, campo) => e?.details?.[campo]?.[0] ?? '';
export function mensajeDe(e) {
    const detalle = Object.values(e?.details ?? {}).flat()[0];
    return detalle || e?.message || 'No se pudo completar la operación.';
}
export const iniciales = (texto) => (texto || '?').split(/\s+/).filter(Boolean).slice(0, 2).map((p) => p[0]).join('').toUpperCase();
