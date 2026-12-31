/* PostgreSQL is authoritative. No child records are seeded or cached in browser storage. */
(() => {
    'use strict';
    const store = window.HopeHavenChildStore;
    let children = [];
    const today = () => new Date().toLocaleDateString('en-CA');
    const value = id => document.getElementById(id)?.value?.trim() || '';
    const CARE_SYNC_KEY = 'hopehaven_care_sync_ts';
    const api = async (url, data, method) => {
        const multipart = typeof FormData !== 'undefined' && data instanceof FormData;
        const response = await fetch(url, {
            method: method || (data ? 'POST' : 'GET'), credentials: 'same-origin', cache: 'no-store',
            headers: {'Accept': 'application/json', ...(!multipart ? {'Content-Type': 'application/json'} : {}), 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content},
            ...(data ? {body: multipart ? data : JSON.stringify(data)} : {})
        });
        const result = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(response.status === 422 ? Object.values(result.errors || {}).flat().join(' ') : response.status === 403 ? 'Database access is available on this computer only.' : (result.message || 'Could not save or load database records. Please try again.'));
        return result;
    };
    function parseMedicalTreatmentMeta(rawTreatment) {
        const raw = String(rawTreatment || '');
        const getField = label => {
            const m = raw.match(new RegExp(label + ':\\s*([^|]+)', 'i'));
            return m ? m[1].trim() : null;
        };
        const hasStructured = /Blood:|Immunization:|Allergies:|Prescriptions:|Doctor:/i.test(raw);
        return {
            bloodType: getField('Blood') || 'Not recorded',
            immunization: getField('Immunization') || 'Not recorded',
            allergies: getField('Allergies') || (hasStructured ? 'Not recorded' : (raw || 'Not recorded')),
            medications: getField('Prescriptions') || (hasStructured ? '' : raw),
            clinicDoctor: getField('Doctor') || 'Not recorded',
            notes: getField('Notes') || ''
        };
    }

    function parseAcademicMeta(followups, educationId) {
        const list = Array.isArray(followups) ? followups : [];
        const tag = `[ACADEMIC #${educationId}]`;
        const matchRow = list.find(item => String(item.Followup_Remarks || '').includes(tag))
            || [...list].reverse().find(item => String(item.Followup_Remarks || '').startsWith('[ACADEMIC'));
        const raw = String(matchRow?.Followup_Remarks || '');
        const getField = label => {
            const m = raw.match(new RegExp(label + ':\\s*([^|]+)', 'i'));
            return m ? m[1].trim() : '';
        };
        return {
            school: getField('School'),
            examName: getField('Exam'),
            examDate: getField('ExamDate'),
            remarks: getField('Remarks')
        };
    }

    const db = window.HopeHavenDatabase = {
        data: {},
        save: (resource, data) => api('/care-data/' + resource, data),
        removeChild: id => api('/care-data/child/' + encodeURIComponent(id), null, 'DELETE'),
        async refresh() {
            const raw = await api('/care-data');
            const toArray = (v) => Array.isArray(v) ? v : (v && typeof v === 'object' ? Object.values(v) : []);
            const data = {
                ...(raw && typeof raw === 'object' ? raw : {}),
                organization: toArray(raw?.organization),
                orphanage: toArray(raw?.orphanage),
                child: toArray(raw?.child),
                education: toArray(raw?.education),
                medical: toArray(raw?.medical),
                appointment: toArray(raw?.appointment),
                followup: toArray(raw?.followup),
                subject: toArray(raw?.subject),
                'subject-result': toArray(raw?.['subject-result']),
            };
            db.data = data;
            children = data.child.map(row => {
                const id = String(row.Child_Id);
                const medical = data.medical.filter(item => String(item.Child_Id) === id).reverse();
                const appointment = data.appointment.filter(item => String(item.Child_Id) === id && item.Appointment_Date >= today()).sort((a,b) => a.Appointment_Date.localeCompare(b.Appointment_Date))[0];
                const education = data.education.filter(item => String(item.Child_Id) === id).reverse();
                const childFollowups = data.followup.filter(item => String(item.Child_Id) === id);
                const papers = education.map(item => {
                    const meta = parseAcademicMeta(childFollowups, item.Education_Id);
                    return {
                        id: item.Education_Id, examName: meta.examName || 'Academic results', term: item.Academic_Year, date: meta.examDate || '',
                        remarks: meta.remarks || '',
                        overallScore: item.Child_Result === null ? undefined : Number(item.Child_Result), status: 'Recorded',
                        subjects: data['subject-result'].filter(result => result.Education_Id === item.Education_Id).map(result => ({name: data.subject.find(subject => subject.Subject_Id === result.Subject_Id)?.Subject_Name || '', score: result.Subject_Score === null ? undefined : Number(result.Subject_Score), grade: result.Subject_Grade || ''}))
                    };
                });
                const latestAcadMeta = parseAcademicMeta(childFollowups, education[0]?.Education_Id);
                const parsedMed = parseMedicalTreatmentMeta(medical[0]?.Medical_Treatment);
                const latestFollowup = childFollowups.filter(item => !String(item.Followup_Remarks || '').startsWith('[ACADEMIC')).slice(-1)[0]?.Followup_Remarks || '';
                return {
                    id, name: row.Child_Name, gender: row.Child_Gender, dob: row.Child_Date_Of_Birth,
                    age: store.calculateAge(row.Child_Date_Of_Birth), preferredName: row.Child_Name.split(' ')[0],
                    dorm: data.orphanage.find(home => home.Orphanage_Id === row.Orphanage_Id)?.Orphanage_Name || '',
                    orphanageId: row.Orphanage_Id, room: '', school: latestAcadMeta.school || 'Not recorded', grade: 'Not recorded', status: 'Registered', admissionDate: '', avatar: row.Child_Photo_Path ? '/care-data/child/' + id + '/photo?v=' + encodeURIComponent(row.Child_Photo_Path.split('/').pop()) : '/favicon.svg',
                    basicMedical: {
                        bloodType: parsedMed.bloodType,
                        allergies: parsedMed.allergies,
                        immunization: parsedMed.immunization,
                        clinicDoctor: parsedMed.clinicDoctor !== 'Not recorded' ? parsedMed.clinicDoctor : (appointment?.Appointment_Purpose || 'Not recorded'),
                        condition: medical[0]?.Medical_Diagnosis || 'Not recorded',
                        medications: parsedMed.medications,
                        medicalNotes: parsedMed.notes || latestFollowup || parsedMed.medications || '',
                        nextClinicDate: appointment?.Appointment_Date || '',
                        nextClinicSpecialty: appointment?.Appointment_Purpose || ''
                    },
                    academic: {gpa:'Not recorded', academicStanding:'Not recorded', attendance: education[0]?.Child_Attendance ?? undefined, overallScore: papers[0]?.overallScore, paperResults: papers},
                    timeline: [...medical.map(item => ({date:item.Medical_Record_Date,title:item.Medical_Diagnosis,detail:item.Medical_Treatment || '',category:'medical'})), ...data.followup.filter(item => String(item.Child_Id) === id).map(item => ({date:item.Followup_Date,title:'Follow-up',detail:item.Followup_Remarks || '',category:'followup'}))]
                };
            });
            populateOrphanages();
            window.ChildWelfareUI?.renderAll();
            window.renderStaffWardRegistry?.();
            document.dispatchEvent(new Event('care-data-loaded'));
            return data;
        }
    };
    store.getAll = () => children;
    store.getById = id => children.find(child => child.id === String(id)) || null;
    // Old synchronous callers must never report a browser-only write as database success.
    ['save','add','update','recordPaperResult','updateMedicalCondition','deleteChild'].forEach(method => {
        store[method] = () => { throw new Error('Use the connected care record form to save this change.'); };
    });
    function populateOrphanages() {
        ['reg_child_dorm','staff_add_dorm'].forEach(id => {
            const el = document.getElementById(id); if (!el) return;
            el.required = true;
            const label = el.closest('.form-group,.staff-field-group')?.querySelector('label'); if (label) label.textContent = 'Orphanage *';
            if (el.tagName === 'SELECT') {
                const selected = el.value; el.replaceChildren(new Option('Choose an orphanage', ''));
                db.data.orphanage?.forEach(row => el.add(new Option(row.Orphanage_Name, String(row.Orphanage_Id))));
                el.value = selected;
            } else if (id === 'staff_add_dorm') {
                const assignedOrph = (document.body?.dataset?.portalOrphanageName || '').trim();
                if (assignedOrph) el.value = assignedOrph;
                else if (!el.value) el.value = el.defaultValue || (db.data.orphanage?.[0]?.Orphanage_Name || '');
            }
        });
        const dormFilter = document.querySelector('select.category-filter[data-filter-target=".searchable-item"]');
        if (dormFilter && Array.isArray(db.data.orphanage) && db.data.orphanage.length > 0) {
            const current = dormFilter.value || 'All';
            dormFilter.replaceChildren(new Option('All Orphanages', 'All'));
            db.data.orphanage.forEach(row => dormFilter.add(new Option(row.Orphanage_Name, row.Orphanage_Name)));
            if ([...dormFilter.options].some(o => o.value === current)) dormFilter.value = current;
            else dormFilter.value = 'All';
        }
    }
    function notify(message, success = false) {
        if (window.showPortalToast) window.showPortalToast(message, success);
        else alert(message);
    }
    const handlers = {
        modal_register_child: form => admission(form, 'reg_child_'),
        modal_staff_add_child: form => admission(form, 'staff_add_'),
        modal_key_paper_result: form => paper(form, false),
        modal_staff_key_paper: form => paper(form, true),
        modal_record_medical: form => medical(form, false),
        modal_staff_record_med: form => medical(form, true),
        modal_health_appointment: form => {
            const specialty = value('health_appointment_specialty');
            const clinic = value('health_appointment_clinic');
            const purpose = clinic ? `${specialty} @ ${clinic}` : specialty;
            return db.save('appointment', {Child_Id:value('health_appointment_child_select'), Appointment_Date:form.querySelector('input[type="date"]').value, Appointment_Purpose:purpose});
        },
        modal_log_vitals: form => {
            const sel = document.getElementById('vitals_child_select');
            const selectedName = sel?.value?.trim() || '';
            const selectedOption = sel?.options[sel.selectedIndex];
            const directId = selectedOption?.dataset?.childId || (Number.isInteger(Number(selectedName)) && Number(selectedName) > 0 ? selectedName : '');
            const matched = directId
                ? children.find(c => String(c.id) === String(directId))
                : children.find(c => String(c.name || '').trim().toLowerCase() === selectedName.toLowerCase());
            const childId = matched?.id || children[0]?.id;
            if (!childId) throw new Error('Select a registered child first.');
            const temp = value('vitals_temp');
            const pulse = value('vitals_pulse');
            const moodSelect = document.getElementById('vitals_mood');
            const mood = moodSelect ? (moodSelect.options[moodSelect.selectedIndex]?.text || moodSelect.value) : '';
            const notes = value('vitals_notes');
            const remarks = `[VITALS] Temp: ${temp}°C | Pulse: ${pulse} BPM | Mood: ${mood}${notes ? ' | Notes: ' + notes : ''}`;
            return db.save('followup', {Child_Id: Number(childId), Followup_Date: today(), Followup_Remarks: remarks});
        }
    };
    async function admission(form, prefix) {
        if (!window.HopeHavenChildPhoto.ready(form)) throw new Error('Please finish selecting a valid child photo.');
        const data = new FormData();
        Object.entries({
            Child_Name:value(prefix+'name'),
            Child_Gender:value(prefix+'gender'),
            Child_Date_Of_Birth:value(prefix+'dob'),
            Orphanage_Id:value(prefix+'dorm'),
            Medical_Diagnosis:value(prefix+'condition'),
            Known_Allergies:value(prefix+'allergies'),
            Intake_Notes:value(prefix+'notes')
        }).forEach(([key,item])=>data.append(key,item));
        const photo = window.HopeHavenChildPhoto.getFile(form);
        if (photo) data.append('photo', photo);
        await db.save('intake', data);
    }
    async function paper(form, staff) {
        const subjects = [...form.querySelectorAll('.subject-score-row')].map(row => {
            const name = row.querySelector(staff ? '.staff-subj-name' : '.subject-name-input').value.trim();
            const raw = row.querySelector(staff ? '.staff-subj-score' : '.subject-score-input').value;
            if (!raw || !Number.isFinite(Number(raw))) throw new Error('Enter a score for every subject.');
            const score = Number(raw);
            return {name, score, grade:window.ChildWelfareUI.scoreToGrade(score)};
        });
        const year = value(staff ? 'staff_paper_term' : 'paper_term');
        const attendance = value(staff ? 'staff_paper_attendance' : 'paper_attendance_input');
        const schoolName = value(staff ? 'staff_paper_school' : 'paper_school_name');
        const examName = value(staff ? 'staff_paper_exam_name' : 'paper_exam_name');
        const examDate = value(staff ? 'staff_paper_date' : 'paper_exam_date');
        const remarks = value(staff ? 'staff_paper_remarks' : 'paper_remarks_input');
        if (attendance !== '' && (!Number.isInteger(Number(attendance)) || Number(attendance) < 0 || Number(attendance) > 366)) {
            throw new Error('School attendance must be a whole number from 0 to 366 days.');
        }
        await db.save('paper', {
            Child_Id:value(staff ? 'staff_paper_child_select' : 'paper_child_select'),
            Academic_Year:year,
            subjects,
            ...(attendance !== '' ? {Child_Attendance:Number(attendance)} : {}),
            ...(schoolName ? {School_Name: schoolName} : {}),
            ...(examName ? {Exam_Name: examName} : {}),
            ...(examDate ? {Exam_Date: examDate} : {}),
            ...(remarks ? {Remarks: remarks} : {})
        });
    }
    async function medical(form, staff) {
        const blood = value(staff ? 'staff_med_blood' : 'med_blood_type');
        const imm = value(staff ? 'staff_med_immunization' : 'med_immunization_select');
        const allergies = value(staff ? 'staff_med_allergies' : 'med_allergies_input');
        const rx = value(staff ? 'staff_med_prescriptions' : 'med_prescriptions_input');
        const clinicDate = value(staff ? 'staff_med_clinic_date' : 'med_next_clinic_date');
        const doctor = value(staff ? 'staff_med_doctor' : 'med_doctor_input');
        const notes = value(staff ? 'staff_med_notes' : 'med_notes_input');

        const parts = [];
        if (rx) parts.push(`Prescriptions: ${rx}`);
        if (allergies) parts.push(`Allergies: ${allergies}`);
        if (blood) parts.push(`Blood: ${blood}`);
        if (imm) parts.push(`Immunization: ${imm}`);
        if (doctor) parts.push(`Doctor: ${doctor}`);
        if (notes) parts.push(`Notes: ${notes}`);

        await db.save('medical', {
            Child_Id:value(staff ? 'staff_med_child_select' : 'med_child_select'),
            Medical_Record_Date:today(),
            Medical_Diagnosis:value(staff ? 'staff_med_condition' : 'med_condition_input'),
            Medical_Treatment:parts.length ? parts.join(' | ') : (rx || null),
            ...(clinicDate ? {Next_Clinic_Date: clinicDate} : {}),
            ...(doctor ? {Clinic_Doctor: doctor} : {}),
            ...(notes ? {Care_Notes: notes} : {})
        });
    }
    document.addEventListener('submit', async event => {
        const form = event.target;
        const modal = form.closest('[id^="modal_"]');
        const handler = handlers[modal?.id]; if (!handler) return;
        event.preventDefault(); event.stopImmediatePropagation();
        if (form.dataset.saving) return;
        form.dataset.saving = 'true';
        const button = form.querySelector('[type="submit"]'); if (button) button.disabled = true;
        try {
            await db.ready;
            await handler(form);
            // A successful write is reported even if a subsequent refresh fails.
            form.reset(); modal.classList.remove('active');
            window.closeModal?.(modal.id); window.closeStaffModal?.(modal.id);
            notify('Record saved.', true);
            window.HopeHavenSync?.write(CARE_SYNC_KEY, String(Date.now()));
            await db.refresh();
        } catch (error) { notify(error.message); }
        finally { delete form.dataset.saving; if (button) button.disabled = false; }
    }, true);
    document.addEventListener('change', async event => {
        const input = event.target;
        if (!input.matches('.saved-child-photo-input') || !input.files[0]) return;
        const file = input.files[0];
        if (!['image/jpeg','image/png','image/webp'].includes(file.type) || file.size > 5 * 1024 * 1024) {
            notify('Choose a JPG, PNG or WebP image up to 5 MB.'); input.value=''; return;
        }
        input.disabled = true;
        try {
            const data = new FormData(); data.append('photo',file);
            await api('/care-data/child/' + encodeURIComponent(input.dataset.childId) + '/photo',data);
            await db.refresh();
            notify('Child photo saved.',true);
        } catch (error) { notify(error.message); }
        finally { input.disabled=false; input.value=''; }
    });
    document.addEventListener('DOMContentLoaded', () => {
        const unavailable = ['update_grade_standing','director_edu_remark'];
        unavailable.forEach(id => {
            const field = document.getElementById(id); if (!field) return;
            field.disabled = true; field.required = false; field.title = 'Unavailable: no matching column in the existing database.';
            const label = field.closest('.form-group,.staff-field-group,div')?.querySelector('label'); if (label) label.textContent += ' (unavailable)';
        });
        ['paper_term','staff_paper_term'].forEach(id => {
            const field=document.getElementById(id); if (!field) return;
            if (!field.value || /term\s*2/i.test(field.value)) {
                field.value=String(new Date().getFullYear());
            }
            field.maxLength=9;
            const label=field.closest('.form-group,.staff-field-group')?.querySelector('label');if(label)label.textContent='Academic Year *';
        });
        const noteButton=document.querySelector('#modal_add_clinical_note .btn-dossier');
        if(noteButton)noteButton.innerHTML='<i class="fas fa-save"></i> Save follow-up note';
        if (window.ChildWelfareUI) {
            window.ChildWelfareUI.confirmDelete = async function (childId) {
                const child = store.getById(childId);
                if (!child) return;
                if (!confirm(`Are you sure you want to permanently delete "${child.name}" (ID #${child.id}) and all associated medical, education, appointment, and follow-up records?`)) {
                    return;
                }
                try {
                    await db.removeChild(child.id);
                    const dossier = document.getElementById('modal_child_dossier');
                    if (dossier) dossier.classList.remove('active');
                    window.closeModal?.('modal_child_dossier');
                    window.HopeHavenSync?.write(CARE_SYNC_KEY, String(Date.now()));
                    await db.refresh();
                    notify(`Child record for ${child.name} deleted.`, true);
                } catch (error) {
                    notify(error.message);
                }
            };
        }
        window.HopeHavenSync?.subscribe(CARE_SYNC_KEY, () => db.refresh().catch(() => {}));
    });
    db.ready = db.refresh();
    db.ready.catch(error => {
        const show = () => notify(error.message);
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', show, {once:true}); else show();
    });
})();
