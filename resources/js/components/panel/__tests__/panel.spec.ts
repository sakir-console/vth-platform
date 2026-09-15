import { flushPromises } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { type ApplicationFields, emptyApplicationFields } from '@/api/institutes';
import { mountWithApp } from '@/test-utils/mount';

import ConfirmDialog from '../ConfirmDialog.vue';
import DocumentUploader from '../DocumentUploader.vue';
import InstituteFieldsForm from '../InstituteFieldsForm.vue';
import StatusBadge from '../StatusBadge.vue';

describe('panel components', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
    });

    it('shows statuses as text, not colour alone', () => {
        const { wrapper } = mountWithApp(StatusBadge, {
            props: { kind: 'application', status: 'more_information_required' },
        });

        expect(wrapper.text()).toBe('আরও তথ্য প্রয়োজন');
        expect(wrapper.classes()).toContain('status-badge--warning');
    });

    it('offers only districts of the chosen division and clears a district outside it', async () => {
        let model: ApplicationFields = { ...emptyApplicationFields(), district: 'sylhet' };
        const { wrapper } = mountWithApp(InstituteFieldsForm, {
            props: {
                modelValue: model,
                'onUpdate:modelValue': async (value: ApplicationFields) => {
                    model = value;
                    await wrapper.setProps({ modelValue: value });
                },
            },
        });

        expect(wrapper.get('select[name="district"]').attributes('disabled')).toBeDefined();

        await wrapper.get('select[name="division"]').setValue('mymensingh');
        await flushPromises();

        const districts = wrapper.findAll('select[name="district"] option').map((option) => option.attributes('value'));
        expect(districts).toEqual(['', 'jamalpur', 'mymensingh', 'netrokona', 'sherpur']);
        expect(model.division).toBe('mymensingh');
        expect(model.district).toBeNull();
    });

    it('asks for the EIIN only when the institute has one and explains that it is not verified', async () => {
        let model: ApplicationFields = { ...emptyApplicationFields(), eiin: '123' };
        const { wrapper } = mountWithApp(InstituteFieldsForm, {
            props: {
                modelValue: model,
                'onUpdate:modelValue': async (value: ApplicationFields) => {
                    model = value;
                    await wrapper.setProps({ modelValue: value });
                },
            },
        });

        expect(wrapper.find('input[name="eiin"]').exists()).toBe(false);

        const [yes, no] = wrapper.findAll('input[name="has_eiin"]');
        await yes!.setValue(true);
        expect(wrapper.find('input[name="eiin"]').exists()).toBe(true);
        expect(wrapper.text()).toContain('ভিটিএইচ সরকারি রেকর্ডের সঙ্গে EIIN মিলিয়ে দেখে না');

        await no!.setValue(true);
        expect(model.has_eiin).toBe(false);
        expect(model.eiin).toBeNull();
        expect(wrapper.text()).toContain('না থাকলেও আবেদন করা যাবে');
    });

    it('checks the file type and size before uploading', async () => {
        const { wrapper } = mountWithApp(DocumentUploader, {
            props: { limits: { max_documents: 5, max_document_bytes: 1024 }, count: 0 },
        });
        const input = wrapper.get('input[type="file"]');

        const choose = async (file: File) => {
            Object.defineProperty(input.element, 'files', { value: [file], configurable: true });
            await input.trigger('change');
        };

        await choose(new File(['MZ'], 'setup.exe'));
        expect(wrapper.text()).toContain('শুধু PDF, JPG, JPEG বা PNG ফাইল দেওয়া যাবে।');

        await choose(new File(['x'.repeat(2048)], 'large.pdf'));
        expect(wrapper.text()).toContain('ফাইলটি ৫ MB-এর চেয়ে বড়।');

        const valid = new File(['%PDF'], 'letter.pdf');
        await choose(valid);
        await wrapper.get('form').trigger('submit');

        expect(wrapper.emitted('upload')?.[0]).toEqual([valid]);
    });

    it('no longer offers uploads once the document limit is reached', () => {
        const { wrapper } = mountWithApp(DocumentUploader, {
            props: { limits: { max_documents: 5, max_document_bytes: 1024 }, count: 5 },
        });

        expect(wrapper.find('input[type="file"]').exists()).toBe(false);
        expect(wrapper.text()).toContain('আর কোনো ফাইল যোগ করা যাবে না');
    });

    it('confirms with the form and cancels with Escape', async () => {
        const { wrapper } = mountWithApp(ConfirmDialog, {
            props: { open: true, title: 'প্রত্যাহার করবেন?', confirmLabel: 'প্রত্যাহার করুন' },
        });

        expect(wrapper.get('[role="dialog"]').attributes('aria-modal')).toBe('true');

        await wrapper.get('form').trigger('submit');
        expect(wrapper.emitted('confirm')).toHaveLength(1);

        await wrapper.get('.p-dialog-backdrop').trigger('keydown', { key: 'Escape' });
        expect(wrapper.emitted('close')).toHaveLength(1);
    });
});
