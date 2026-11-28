<template>
  <div class="cc" :class="{ 'cc--menu': menuAbierto }">
    <!-- Menú lateral: identidad de la plataforma y secciones del Centro de Control -->
    <aside class="cc__lateral" aria-label="Centro de Control">
      <div class="cc__marca">
        <span class="cc__logo">
          <img v-if="organizacion.logo('compacto')" :src="organizacion.logo('compacto')" :alt="organizacion.nombre" />
          <span v-else>{{ (organizacion.nombreCorto || 'SG').slice(0, 2) }}</span>
        </span>
        <span class="cc__marca-textos">
          <strong>{{ organizacion.nombre || 'Plataforma' }}</strong>
          <small>Centro de Control</small>
        </span>
      </div>

      <nav class="cc__nav">
        <template v-for="grupo in grupos" :key="grupo.titulo">
          <p class="cc__grupo">{{ grupo.titulo }}</p>
          <RouterLink v-for="e in grupo.enlaces" :key="e.texto" :to="e.to" class="cc__enlace"
                      :class="{ 'cc__enlace--activo': activo(e) }" @click="menuAbierto = false">
            <AppIcon :name="e.icono" :size="18" />
            <span>{{ e.texto }}</span>
            <em v-if="e.cuenta" class="cc__cuenta">{{ e.cuenta }}</em>
          </RouterLink>
        </template>

        <template v-if="tieneOrganizacion">
          <p class="cc__grupo">Organización matriz</p>
          <button type="button" class="cc__enlace cc__enlace--matriz" @click="irAMiOrganizacion">
            <AppIcon name="externo" :size="18" />
            <span>Ir a mi organización<small>{{ organizacion.activa?.nombre_corto || organizacion.activa?.nombre }}</small></span>
          </button>
        </template>
      </nav>

      <div class="cc__pie">
        <UserAvatar :nombre="auth.usuario?.nombre" :foto="auth.usuario?.foto_url" :size="34" />
        <span class="cc__pie-textos">
          <strong>{{ auth.usuario?.nombre }}</strong>
          <small>Operador · {{ auth.permisosPlataforma.length }} permiso{{ auth.permisosPlataforma.length === 1 ? '' : 's' }}</small>
        </span>
      </div>
    </aside>
    <div class="cc__velo" aria-hidden="true" @click="menuAbierto = false" />

    <div class="cc__principal">
      <header class="cc__barra">
        <button type="button" class="cc__icono cc__hamburguesa" aria-label="Abrir menú" @click="menuAbierto = true">
          <AppIcon name="menu" :size="22" />
        </button>
        <div class="cc__contexto">
          <span class="cc__chip"><span class="cc__punto" aria-hidden="true" />Plataforma</span>
          <span class="cc__titulo">{{ tituloSeccion }}</span>
        </div>
        <div class="cc__acciones">
          <button v-if="tieneOrganizacion" type="button" class="cc__ir" @click="irAMiOrganizacion">
            <AppIcon name="externo" :size="16" /><span>Ir a mi organización</span>
          </button>
          <button type="button" class="cc__icono" :aria-label="ui.tema === 'light' ? 'Modo oscuro' : 'Modo claro'" @click="ui.alternarTema($event)">
            <AppIcon :name="ui.tema === 'light' ? 'luna' : 'sol'" :size="19" />
          </button>
          <div class="cc__usuario">
            <button type="button" class="cc__perfil" :aria-expanded="menuUsuario" aria-haspopup="menu" @click="menuUsuario = !menuUsuario">
              <UserAvatar :nombre="auth.usuario?.nombre" :foto="auth.usuario?.foto_url" :size="32" />
              <AppIcon name="chevron-abajo" :size="15" />
            </button>
            <div v-if="menuUsuario" class="cc__menu" role="menu" @keydown.esc="menuUsuario = false">
              <div class="cc__menu-cabecera">
                <strong>{{ auth.usuario?.nombre }}</strong>
                <span>{{ auth.usuario?.email }}</span>
                <span class="cc__rol"><AppIcon name="escudo" :size="12" />Operador de plataforma</span>
              </div>
              <button v-if="tieneOrganizacion" type="button" role="menuitem" @click="irAMiOrganizacion"><AppIcon name="externo" :size="16" />Ir a mi organización</button>
              <button type="button" role="menuitem" class="cc__salir" :disabled="saliendo" @click="salir"><AppIcon name="salir" :size="16" />Cerrar sesión</button>
            </div>
          </div>
        </div>
      </header>

      <main class="cc__contenido">
        <!-- El Centro de Control exige la verificación en dos pasos (la API también). -->
        <section v-if="!auth.usuario?.dos_factores" class="cc__2fa">
          <div class="cc__2fa-intro">
            <AppIcon name="candado" :size="28" />
            <div>
              <h1>Activa la verificación en dos pasos</h1>
              <p>El Centro de Control administra todas las organizaciones: antes de usarlo, protege tu cuenta con un código de tu app autenticadora.</p>
            </div>
          </div>
          <DosFactoresCard :activo="false" @cambio="auth.resolverSesion()" />
        </section>
        <RouterView v-else v-slot="{ Component }">
          <Transition name="cc-vista" mode="out-in">
            <component :is="Component" />
          </Transition>
        </RouterView>
      </main>
    </div>
  </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AppIcon from '../ui/AppIcon.vue';
import UserAvatar from '../ui/UserAvatar.vue';
import DosFactoresCard from '../perfil/DosFactoresCard.vue';
import { useAuthStore } from '../../stores/auth';
import { useOrganizacionStore } from '../../stores/organizacion';
import { useUiStore } from '../../stores/ui';
import { entrarAOrganizacion } from '../../contextoTrabajo';

/**
 * Centro de Control de la plataforma: interfaz PROPIA del equipo operador, distinta
 * del SGSI de una organización. Las secciones se muestran según los permisos del
 * operador (la API vuelve a exigir cada uno). «Ir a mi organización» abre el SGSI
 * existente de la organización matriz con la misma sesión.
 */
const auth = useAuthStore();
const organizacion = useOrganizacionStore();
const ui = useUiStore();
const route = useRoute();
const router = useRouter();
const menuAbierto = ref(false);
const menuUsuario = ref(false);
const saliendo = ref(false);

const puede = (p) => auth.puedePlataforma(p);
const tieneOrganizacion = computed(() => organizacion.disponibles.length > 0 && Boolean(organizacion.activa));

const grupos = computed(() => [
    { titulo: 'Centro de Control', enlaces: [
        { texto: 'Resumen', icono: 'dashboard', to: { name: 'plataforma' }, exacto: true },
        { texto: 'Organizaciones', icono: 'capas', to: { name: 'plataforma.organizaciones' } },
        puede('organizaciones.crear') && { texto: 'Crear organización', icono: 'mas', to: { name: 'plataforma.organizaciones', query: { nueva: '1' } }, nueva: true },
        { texto: 'Invitaciones', icono: 'correo', to: { name: 'plataforma.invitaciones' } },
    ].filter(Boolean) },
    { titulo: 'Administración de plataforma', enlaces: [
        puede('operadores.gestionar') && { texto: 'Operadores y permisos', icono: 'usuarios', to: { name: 'plataforma.operadores' } },
    ].filter(Boolean) },
    { titulo: 'Operaciones', enlaces: [
        puede('soporte.gestionar') && { texto: 'Solicitudes de soporte', icono: 'bandeja', to: { name: 'plataforma.soporte' } },
        puede('bitacora.ver') && { texto: 'Bitácora', icono: 'bitacora', to: { name: 'plataforma.bitacora' } },
    ].filter(Boolean) },
].filter((g) => g.enlaces.length));

function activo(e) {
    if (e.nueva) return false;
    if (e.exacto) return route.name === e.to.name;
    return route.name === e.to.name && route.query.nueva !== '1';
}
const TITULOS = {
    plataforma: 'Resumen', 'plataforma.organizaciones': 'Organizaciones', 'plataforma.invitaciones': 'Invitaciones',
    'plataforma.operadores': 'Operadores de plataforma', 'plataforma.soporte': 'Solicitudes de soporte', 'plataforma.bitacora': 'Bitácora de plataforma',
};
const tituloSeccion = computed(() => TITULOS[route.name] ?? 'Centro de Control');
watch(() => route.fullPath, () => { menuUsuario.value = false; });

function irAMiOrganizacion() {
    entrarAOrganizacion();
    router.push({ name: 'dashboard' });
}
async function salir() {
    saliendo.value = true;
    try {
        await auth.cerrarSesion();
    } finally {
        router.replace({ name: 'login' });
    }
}
</script>

<style scoped>
.cc { --cc-lateral: 264px; min-height: 100vh; min-height: 100dvh; background: var(--bg); color: var(--text); }

/* ---------- Menú lateral ---------- */
.cc__lateral {
    position: fixed; inset: 0 auto 0 0; width: var(--cc-lateral); z-index: 40;
    display: flex; flex-direction: column; gap: 6px; padding: 18px 14px;
    background:
        radial-gradient(120% 60% at 0% 0%, color-mix(in srgb, var(--c-primary) 34%, transparent) 0%, transparent 60%),
        linear-gradient(180deg, #0D1419 0%, #111A20 100%);
    color: #E8EEF0; border-right: 1px solid rgba(255, 255, 255, 0.06);
}
.cc__marca { display: flex; align-items: center; gap: 12px; padding: 4px 6px 16px; border-bottom: 1px solid rgba(255, 255, 255, 0.08); }
.cc__logo {
    flex: none; display: grid; place-items: center; width: 42px; height: 42px; border-radius: 12px; overflow: hidden;
    background: #fff; color: var(--c-primary); font-weight: 800; font-size: 15px; box-shadow: 0 6px 18px rgba(0, 0, 0, 0.35);
}
.cc__logo img { width: 100%; height: 100%; object-fit: contain; padding: 4px; }
.cc__marca-textos { display: grid; min-width: 0; }
.cc__marca-textos strong { font-size: 14px; line-height: 1.25; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.cc__marca-textos small { font-size: 11px; font-weight: 700; letter-spacing: 0.12em; text-transform: uppercase; color: color-mix(in srgb, var(--c-primary) 55%, #ffffff); }

.cc__nav { flex: 1; overflow-y: auto; display: grid; align-content: start; gap: 2px; padding-top: 6px; }
.cc__grupo { margin: 14px 10px 6px; font-size: 10.5px; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: rgba(232, 238, 240, 0.45); }
.cc__enlace {
    position: relative; display: flex; align-items: center; gap: 11px; width: 100%; padding: 9px 12px; border-radius: 10px;
    color: rgba(232, 238, 240, 0.78); text-decoration: none; font: inherit; font-size: 14px; font-weight: 500;
    background: transparent; border: 0; cursor: pointer; text-align: left; transition: background 160ms, color 160ms;
}
.cc__enlace:hover { background: rgba(255, 255, 255, 0.06); color: #fff; }
.cc__enlace--activo { background: rgba(255, 255, 255, 0.09); color: #fff; }
.cc__enlace--activo::before { content: ''; position: absolute; left: -14px; top: 8px; bottom: 8px; width: 3px; border-radius: 0 3px 3px 0; background: var(--c-primary); }
.cc__enlace span { display: grid; min-width: 0; }
.cc__enlace small { font-size: 11.5px; color: rgba(232, 238, 240, 0.5); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.cc__enlace--matriz { border: 1px dashed rgba(255, 255, 255, 0.16); }
.cc__cuenta { margin-left: auto; font-style: normal; font-size: 11px; font-weight: 700; padding: 1px 7px; border-radius: 999px; background: var(--c-primary); color: var(--on-primary, #fff); }
.cc__pie { display: flex; align-items: center; gap: 10px; padding: 12px 8px 2px; border-top: 1px solid rgba(255, 255, 255, 0.08); }
.cc__pie-textos { display: grid; min-width: 0; }
.cc__pie-textos strong { font-size: 13px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.cc__pie-textos small { font-size: 11.5px; color: rgba(232, 238, 240, 0.55); }
.cc__velo { display: none; }

/* ---------- Barra superior ---------- */
.cc__principal { margin-left: var(--cc-lateral); min-width: 0; }
.cc__barra {
    position: sticky; top: 0; z-index: 30; display: flex; align-items: center; gap: 12px; height: 64px; padding: 0 28px;
    background: color-mix(in srgb, var(--surface) 86%, transparent); backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px);
    border-bottom: 1px solid var(--border);
}
.cc__contexto { display: flex; align-items: center; gap: 12px; min-width: 0; flex: 1; }
.cc__chip {
    display: inline-flex; align-items: center; gap: 7px; padding: 4px 10px; border-radius: 999px; flex: none;
    font-size: 11px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase;
    background: var(--c-primary-soft); color: var(--c-primary-strong, var(--c-primary));
}
.cc__punto { width: 7px; height: 7px; border-radius: 50%; background: var(--c-primary); box-shadow: 0 0 0 3px color-mix(in srgb, var(--c-primary) 25%, transparent); }
.cc__titulo { font-weight: 700; font-size: 15px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.cc__acciones { display: flex; align-items: center; gap: 8px; }
.cc__icono {
    display: grid; place-items: center; width: 38px; height: 38px; border-radius: 10px; border: 1px solid var(--border);
    background: var(--surface); color: var(--text-muted); cursor: pointer;
}
.cc__icono:hover { color: var(--c-primary); border-color: var(--c-primary); }
.cc__hamburguesa { display: none; }
.cc__ir {
    display: inline-flex; align-items: center; gap: 7px; height: 38px; padding: 0 14px; border-radius: 10px; cursor: pointer;
    border: 1px solid var(--border); background: var(--surface); color: var(--text); font: inherit; font-size: 13.5px; font-weight: 600;
}
.cc__ir:hover { border-color: var(--c-primary); color: var(--c-primary); }
.cc__usuario { position: relative; }
.cc__perfil { display: flex; align-items: center; gap: 4px; padding: 3px 6px 3px 3px; border-radius: 999px; border: 1px solid var(--border); background: var(--surface); color: var(--text-muted); cursor: pointer; }
.cc__menu {
    position: absolute; right: 0; top: calc(100% + 8px); width: 270px; padding: 8px; border-radius: 14px; z-index: 50;
    background: var(--surface-raised, var(--surface)); border: 1px solid var(--border); box-shadow: var(--shadow-lg);
    display: grid; gap: 2px;
}
.cc__menu-cabecera { display: grid; gap: 2px; padding: 8px 10px 12px; border-bottom: 1px solid var(--border); margin-bottom: 4px; }
.cc__menu-cabecera span { font-size: 12.5px; color: var(--text-muted); overflow-wrap: anywhere; }
.cc__rol { display: inline-flex !important; align-items: center; gap: 5px; margin-top: 4px; color: var(--c-primary) !important; font-weight: 600; }
.cc__menu button { display: flex; align-items: center; gap: 10px; padding: 9px 10px; border-radius: 9px; border: 0; background: transparent; color: var(--text); font: inherit; font-size: 14px; cursor: pointer; text-align: left; }
.cc__menu button:hover { background: var(--surface-hover); }
.cc__salir { color: var(--c-risk) !important; }

/* ---------- Contenido ---------- */
.cc__contenido { padding: 28px; max-width: 1320px; margin: 0 auto; }
.cc__2fa { max-width: 640px; margin: 24px auto; display: grid; gap: 20px; }
.cc__2fa-intro { display: flex; gap: 16px; align-items: flex-start; color: var(--c-primary); }
.cc__2fa-intro h1 { margin: 0 0 6px; font-size: 1.4rem; color: var(--text); }
.cc__2fa-intro p { margin: 0; color: var(--text-muted); }

.cc-vista-enter-active, .cc-vista-leave-active { transition: opacity 160ms var(--ease, ease), transform 160ms var(--ease, ease); }
.cc-vista-enter-from { opacity: 0; transform: translateY(6px); }
.cc-vista-leave-to { opacity: 0; }

/* ---------- Tablet y celular ---------- */
@media (max-width: 1024px) {
    .cc__lateral { transform: translateX(-100%); transition: transform 220ms var(--ease, ease); box-shadow: none; }
    .cc--menu .cc__lateral { transform: none; box-shadow: 0 0 60px rgba(0, 0, 0, 0.45); }
    .cc--menu .cc__velo { display: block; position: fixed; inset: 0; z-index: 35; background: rgba(5, 10, 12, 0.5); }
    .cc__principal { margin-left: 0; }
    .cc__hamburguesa { display: grid; }
}
@media (max-width: 640px) {
    .cc__barra { padding: 0 16px; padding-top: env(safe-area-inset-top, 0px); height: calc(60px + env(safe-area-inset-top, 0px)); }
    .cc__contenido { padding: 18px 16px 48px; }
    .cc__ir span, .cc__titulo { display: none; }
    .cc__ir { padding: 0 11px; }
}
@media (prefers-reduced-motion: reduce) {
    .cc-vista-enter-active, .cc-vista-leave-active, .cc__lateral { transition: none; }
}
</style>
