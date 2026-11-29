import { describe, it, expect } from 'vitest';
import { mount } from '@vue/test-utils';
import AppInput from '../components/ui/AppInput.vue';

/** iPhone: correo pegado con caracteres invisibles o puesto por el autorrelleno (solo `change`). */
describe('AppInput de correo', () => {
    it('el autorrelleno que solo dispara «change» también actualiza el valor', async () => {
        const w = mount(AppInput, { props: { modelValue: '', type: 'email' } });
        const input = w.find('input');
        input.element.value = 'ana@demo.test';
        await input.trigger('change');
        expect(w.emitted('update:modelValue')?.at(-1)).toEqual(['ana@demo.test']);
    });

    it('quita los caracteres invisibles y espacios de un correo pegado', async () => {
        const w = mount(AppInput, { props: { modelValue: '', type: 'email' } });
        const input = w.find('input');
        input.element.value = '‪⁨ana@demo.test⁩‬ ';
        await input.trigger('input');
        expect(w.emitted('update:modelValue')?.at(-1)).toEqual(['ana@demo.test']);
        expect(input.element.value).toBe('ana@demo.test');
        expect(input.attributes('autocapitalize')).toBe('none');
    });

    it('un campo de texto normal conserva lo que se escribe', async () => {
        const w = mount(AppInput, { props: { modelValue: '' } });
        const input = w.find('input');
        input.element.value = ' Hola ';
        await input.trigger('input');
        expect(w.emitted('update:modelValue')?.at(-1)).toEqual([' Hola ']);
    });
});
