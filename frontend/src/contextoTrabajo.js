/**
 * Centro de Control: un operador de plataforma trabaja en DOS contextos
 * explícitos, por pestaña (sessionStorage):
 *  - 'plataforma'   → Centro de Control (pantalla inicial al entrar);
 *  - 'organizacion' → el SGSI de su organización (tras «Ir a mi organización»).
 * Solo decide qué pantalla mostrar: la sesión no cambia y la API sigue validando
 * la membresía y los permisos en cada petición.
 */
const CLAVE = 'sgsi_contexto_trabajo';

export function enOrganizacion() {
    try {
        return sessionStorage.getItem(CLAVE) === 'organizacion';
    } catch {
        return false;
    }
}

function fijar(valor) {
    try {
        if (valor) sessionStorage.setItem(CLAVE, valor);
        else sessionStorage.removeItem(CLAVE);
    } catch {
        // sin almacenamiento: el operador vuelve al Centro de Control
    }
}

export const entrarAOrganizacion = () => fijar('organizacion');
export const volverAlCentro = () => fijar('plataforma');
export const olvidarContextoTrabajo = () => fijar(null);
