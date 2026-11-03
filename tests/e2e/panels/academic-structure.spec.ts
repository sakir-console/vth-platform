import { expect, type Page, test } from '@playwright/test';

import {
    apiSignIn,
    call,
    changeFirstPassword,
    createApprovedInstitute,
    createInstructor,
    createStudent,
    type CreatedStudent,
    data,
    runSuffix,
    staffSignIn,
    violations,
} from '../support/full-stack';
import { expectRowActionReachableOnPhone } from '../support/layout';
import { capture, overflowProblems, resetPhase, writeIndex } from '../support/screenshots';

/**
 * Full-stack Phase 2 against vth_platform_test: academic sessions, classes,
 * sections, subjects, enrolments with roll numbers and their history,
 * instructor assignments and what they grant, planned enrolments in a draft
 * session, closure, and the student and guardian class cards. Accessibility
 * (WCAG 2.1 A/AA) is checked on every academic page, and review screenshots
 * are saved to storage/playwright/screenshots/phase-2 with an index.html.
 *
 * Every run builds a fresh institute and fresh accounts through the real
 * API. Tests run in order and share state.
 */
const PHASE = 2;
const RUN = runSuffix();
const HEAD_PHONE = `0183${RUN}`;
const HEAD_PASSWORD = 'academic head pass phrase';
const INSTRUCTOR_PHONE = `0193${RUN}`;
const INSTRUCTOR_PASSWORD = 'academic teacher pass phrase';
const GUARDIAN_PHONE = `0163${RUN}`;
const GUARDIAN_PASSWORD = 'academic guardian pass phrase';
const STUDENT_PASSWORD = 'academic student pass phrase';
const EIIN = `6${RUN}`;
const INSTITUTE = `শ্রেণি পরীক্ষা বিদ্যালয় ${RUN}`;
const INSTRUCTOR = `ই-টু-ই শ্রেণিশিক্ষক ${RUN}`;
const GUARDIAN = `ই-টু-ই অভিভাবক ${RUN}`;
/** Roll 007, a Bangla-digit roll, no roll, and a roll that changes. */
const STUDENTS = [`রিয়া ${RUN}`, `তানভীর ${RUN}`, `মিম ${RUN}`, `সাকিব ${RUN}`] as const;
const SESSION_A = `${RUN}-A`;
const SESSION_B = `${RUN}-B`;
const CLASS_3 = 'তৃতীয় শ্রেণি';
const SECTION = 'ক';
const SECTION_LABEL = `${CLASS_3} — ${SECTION}`;

const ADMIN_ROLE = 'Institute Admin';
const INSTRUCTOR_ROLE = 'Instructor';

test.describe.configure({ mode: 'serial' });

let instituteId = '';
let students: CreatedStudent[] = [];
let sessionAPath = '';
let sectionAPath = '';
let rosterPath = '';
let assignmentId = '';

/** Captures the page and fails when it scrolls horizontally at 1440 or 375 px. */
async function shot(page: Page, name: string, title: string, role: string) {
    const measurements = await capture(page, { phase: PHASE, name, title, role });
    expect(overflowProblems(measurements), `horizontal overflow on "${name}"`).toEqual([]);
}

async function expectAccessible(page: Page) {
    expect(await violations(page)).toEqual([]);
}

/** Enrols one student from the unenrolled list of the open session page. */
async function enrol(page: Page, name: string, roll: string | null) {
    await page
        .getByRole('row')
        .filter({ hasText: name })
        .getByRole('button', { name: 'ভর্তি করুন', exact: true })
        .click();
    const dialog = page.getByRole('dialog', { name: `${name}-কে ভর্তি করুন` });
    await expect(dialog).toBeVisible();
    await dialog.locator('select[name="class_section_id"]').selectOption({ label: SECTION_LABEL });

    if (roll !== null) {
        await dialog.locator('input[name="roll_number"]').fill(roll);
    }

    await dialog.getByRole('button', { name: 'ভর্তি করুন', exact: true }).click();
    await expect(dialog).toBeHidden();
    await expect(page.getByText(`${name} ভর্তি হয়েছে।`)).toBeVisible();
}

/** Creates a draft session from the sessions list and opens it. */
async function createSession(page: Page, name: string) {
    await page.goto(`/institute/${instituteId}/academics`);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('শিক্ষাবর্ষ');
    await page.getByRole('button', { name: 'নতুন সেশন' }).click();

    const dialog = page.getByRole('dialog', { name: 'নতুন সেশন' });
    const year = new Date().getFullYear() + 1;
    await expect(dialog.locator('input[name="starts_on"]')).toHaveValue(`${year}-01-01`);
    await expect(dialog.locator('input[name="ends_on"]')).toHaveValue(`${year}-12-31`);
    await dialog.locator('input[name="name"]').fill(name);
    await dialog.getByRole('button', { name: 'সংরক্ষণ করুন' }).click();
    await expect(dialog).toBeHidden();
    await expect(page.getByText('সেশন তৈরি হয়েছে।')).toBeVisible();
    await expect(page.getByRole('row').filter({ hasText: name })).toContainText('খসড়া');
}

/** Adds Class 3 to the open draft session page and opens the class. */
async function addClass3(page: Page) {
    await page.getByRole('button', { name: 'শ্রেণি যোগ করুন' }).click();
    const dialog = page.getByRole('dialog', { name: 'শ্রেণি যোগ করুন' });
    await dialog.locator('select[name="academic_level_id"]').selectOption({ label: CLASS_3 });
    await dialog.getByRole('button', { name: 'শ্রেণি যোগ করুন' }).click();
    await expect(dialog).toBeHidden();
    await expect(page.getByText('পরিবর্তন সংরক্ষণ হয়েছে।')).toBeVisible();
    await page.getByRole('link', { name: CLASS_3, exact: true }).click();
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(CLASS_3);
}

async function addSection(page: Page, name: string) {
    await page.getByRole('button', { name: 'শাখা যোগ করুন' }).click();
    const dialog = page.getByRole('dialog', { name: 'শাখা যোগ করুন' });
    await dialog.locator('input[name="name"]').fill(name);
    await dialog.getByRole('button', { name: 'সংরক্ষণ করুন' }).click();
    await expect(dialog).toBeHidden();
    await expect(page.getByRole('link', { name, exact: true })).toBeVisible();
}

async function addSubject(page: Page, label: string) {
    await page.getByRole('button', { name: 'বিষয় যোগ করুন' }).click();
    const dialog = page.getByRole('dialog', { name: 'বিষয় যোগ করুন' });
    await dialog.locator('select[name="subject_id"]').selectOption({ label });
    await dialog.getByRole('button', { name: 'সংরক্ষণ করুন' }).click();
    await expect(dialog).toBeHidden();
    await expect(page.getByText('পরিবর্তন সংরক্ষণ হয়েছে।')).toBeVisible();
}

function academicCard(page: Page, heading: string) {
    return page.getByRole('region', { name: heading });
}

test.beforeEach(async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
});

test.afterAll(() => {
    writeIndex(PHASE, 'Phase 2 — Academic structure and assignments');
});

test.describe('Phase 2 academic structure and assignments (full stack)', () => {
    test('a fresh institute, an instructor, four students and a verified guardian are prepared through the API', async ({
        page,
    }) => {
        resetPhase(PHASE);

        instituteId = await createApprovedInstitute(page, {
            headName: 'শ্রেণি পরীক্ষার প্রধান',
            headPhone: HEAD_PHONE,
            headPassword: HEAD_PASSWORD,
            instituteName: INSTITUTE,
            eiin: EIIN,
        });

        const instructor = await createInstructor(page, instituteId, HEAD_PASSWORD, {
            displayName: INSTRUCTOR,
            phone: INSTRUCTOR_PHONE,
        });
        students = [];
        for (const [index, name] of STUDENTS.entries()) {
            students.push(
                await createStudent(
                    page,
                    instituteId,
                    HEAD_PASSWORD,
                    name,
                    index === 0 ? { displayName: GUARDIAN, phone: GUARDIAN_PHONE, relationship: 'mother' } : undefined,
                ),
            );
        }
        expect(students[0].guardian?.state).toBe('created');

        // Every created account must replace its one-time temporary password first.
        await apiSignIn(page, INSTRUCTOR_PHONE, instructor.temporaryPassword);
        await changeFirstPassword(page, instructor.temporaryPassword, INSTRUCTOR_PASSWORD);

        for (const student of students) {
            await apiSignIn(page, student.username, student.temporaryPassword, 'username');
            await changeFirstPassword(page, student.temporaryPassword, STUDENT_PASSWORD);
        }

        await apiSignIn(page, GUARDIAN_PHONE, students[0].guardian?.temporaryPassword ?? '', 'phone');
        await changeFirstPassword(page, students[0].guardian?.temporaryPassword ?? '', GUARDIAN_PASSWORD);
        const overview = await data(await call(page, 'GET', '/api/v1/guardian/overview'));
        expect(overview.children).toHaveLength(1);
    });

    test('the Institute Admin signs in and builds session A with Class 3, two sections and three subjects', async ({
        page,
    }) => {
        await staffSignIn(page, HEAD_PHONE, HEAD_PASSWORD);
        await page.getByRole('link', { name: `${INSTITUTE} — প্রতিষ্ঠানের প্যানেল` }).click();
        await page.getByRole('link', { name: 'সেশন', exact: true }).click();
        await expect(page).toHaveURL(new RegExp(`/institute/${instituteId}/academics$`));
        await expect(page.getByText('এখনও কোনো সেশন নেই।', { exact: false })).toBeVisible();
        await expectAccessible(page);

        await createSession(page, SESSION_A);
        await expectAccessible(page);
        await shot(page, 'sessions-list-draft', `Sessions list with ${SESSION_A} as a draft`, ADMIN_ROLE);

        await page.getByRole('link', { name: SESSION_A, exact: true }).click();
        await expect(page.getByRole('heading', { level: 1 })).toHaveText(SESSION_A);
        sessionAPath = new URL(page.url()).pathname;
        await expect(page.getByText('এখনও কোনো শ্রেণি নেই।', { exact: false })).toBeVisible();
        await expectAccessible(page);

        await addClass3(page);
        await expect(page.getByText('এখনও কোনো শাখা নেই।')).toBeVisible();
        await addSection(page, SECTION);
        await addSection(page, 'খ');

        // Adding the class offers its compulsory catalog subjects at once.
        const subjects = page.getByRole('region', { name: 'বিষয়' }).getByRole('listitem');
        await expect(subjects).toHaveCount(3);
        await expect(subjects.nth(0)).toContainText('বাংলা');
        await expect(subjects.nth(1)).toContainText('ইংরেজি');
        await expect(subjects.nth(2)).toContainText('গণিত');
        await expect(page.getByText('এই শ্রেণির সব বিষয় যোগ করা হয়েছে।')).toBeVisible();
        await expect(page.getByRole('button', { name: 'বিষয় যোগ করুন' })).toHaveCount(0);

        // An unused subject can be archived and then added back.
        await subjects.filter({ hasText: 'ইংরেজি' }).getByRole('button', { name: 'আর্কাইভ করুন' }).click();
        const archive = page.getByRole('dialog', { name: 'বিষয়টি আর্কাইভ করবেন?' });
        await expectAccessible(page);
        await archive.getByRole('button', { name: 'আর্কাইভ করুন' }).click();
        await expect(archive).toBeHidden();
        await expect(page.getByText('আর্কাইভ হয়েছে।')).toBeVisible();
        await expect(subjects.filter({ hasText: 'ইংরেজি' })).toContainText('আর্কাইভ');
        await addSubject(page, 'ইংরেজি');
        await expect(subjects).toHaveCount(3);
        await expect(
            subjects.filter({ hasText: 'ইংরেজি' }).getByRole('button', { name: 'আর্কাইভ করুন' }),
        ).toBeVisible();
        await expect(page.getByText('এই শ্রেণির সব বিষয় যোগ করা হয়েছে।')).toBeVisible();
        await expect(page.getByRole('button', { name: 'বিষয় যোগ করুন' })).toHaveCount(0);
        await expectAccessible(page);
        await shot(
            page,
            'class-3-sections-subjects',
            'Class 3 of session A: sections ক, খ and three subjects',
            ADMIN_ROLE,
        );

        await page.getByRole('link', { name: SECTION, exact: true }).click();
        await expect(page.getByRole('heading', { level: 1 })).toHaveText(`শাখা ${SECTION}`);
        sectionAPath = new URL(page.url()).pathname;
        await expect(page.getByText('এই শাখায় এখনও কোনো শিক্ষার্থী নেই।')).toBeVisible();
        await expectAccessible(page);

        await page.goto(sessionAPath);
        await expect(page.getByRole('link', { name: CLASS_3, exact: true })).toBeVisible();
        await expect(page.getByText(/শাখা:\s*২\s*·\s*বিষয়:\s*৩/)).toBeVisible();
        await expect(page.getByRole('button', { name: 'সেশন চালু করুন' })).toBeVisible();
        await shot(page, 'session-a-draft-classes', `Session ${SESSION_A} (draft) with Class 3`, ADMIN_ROLE);
    });

    test('the Institute Admin enrols students with normalised rolls and a roll change keeps its history', async ({
        page,
    }) => {
        await apiSignIn(page, HEAD_PHONE, HEAD_PASSWORD);
        await page.goto(sessionAPath);
        await page.getByRole('link', { name: 'ভর্তি হয়নি এমন শিক্ষার্থী' }).click();
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('ভর্তি হয়নি এমন শিক্ষার্থী');
        for (const name of STUDENTS) {
            await expect(page.getByRole('row').filter({ hasText: name })).toContainText('নেই');
        }
        await expectAccessible(page);
        await shot(
            page,
            'unenrolled-session-a',
            'Unenrolled students of session A (current enrolment: none)',
            ADMIN_ROLE,
        );

        await enrol(page, STUDENTS[0], '007');
        await enrol(page, STUDENTS[1], '০১২');
        await enrol(page, STUDENTS[2], null);
        await enrol(page, STUDENTS[3], '010');
        await expect(page.getByText('এই সেশনে সব শিক্ষার্থীর ভর্তি আছে।')).toBeVisible();

        await page.goto(sectionAPath);
        const rows = page.getByRole('row');
        await expect(
            rows.filter({ hasText: STUDENTS[0] }).getByRole('cell', { name: '007', exact: true }),
        ).toBeVisible();
        // Bangla digits are stored as ASCII digits, leading zero kept.
        await expect(
            rows.filter({ hasText: STUDENTS[1] }).getByRole('cell', { name: '012', exact: true }),
        ).toBeVisible();
        await expect(rows.filter({ hasText: STUDENTS[2] })).toContainText('রোল নম্বর নেই');
        for (const name of STUDENTS) {
            await expect(rows.filter({ hasText: name })).toContainText('পরিকল্পিত');
        }
        await expectAccessible(page);

        await rows.filter({ hasText: STUDENTS[3] }).getByRole('button', { name: 'রোল বদলান' }).click();
        const dialog = page.getByRole('dialog', { name: 'রোল নম্বর বদলান' });
        await expect(dialog.locator('input[name="roll_number"]')).toHaveValue('010');
        await dialog.locator('input[name="roll_number"]').fill('011');
        await expectAccessible(page);
        await dialog.getByRole('button', { name: 'সংরক্ষণ করুন' }).click();
        await expect(dialog).toBeHidden();
        await expect(page.getByText('রোল নম্বর সংরক্ষণ হয়েছে।')).toBeVisible();
        await expect(
            rows.filter({ hasText: STUDENTS[3] }).getByRole('cell', { name: '011', exact: true }),
        ).toBeVisible();
        await shot(
            page,
            'section-a-roster-planned',
            'Section ক roster of session A: four planned enrolments',
            ADMIN_ROLE,
        );
        // On a phone the roster's row actions are behind the scroll edge, which shows it, and reachable by keyboard.
        await expectRowActionReachableOnPhone(
            page,
            page.locator('.data-table-wrap').filter({ has: rows.filter({ hasText: STUDENTS[0] }) }),
            rows.filter({ hasText: STUDENTS[0] }).getByRole('button', { name: 'রোল বদলান' }),
        );

        await page.getByRole('link', { name: STUDENTS[3], exact: true }).click();
        await expect(page.getByRole('heading', { level: 1 })).toHaveText(STUDENTS[3]);
        const history = page.getByRole('region', { name: 'ইতিহাস' });
        await expect(history.getByText(/010\s*→\s*011/)).toBeVisible();
        await expect(history.getByText(/—\s*→\s*010/)).toBeVisible();
        await expect(page.getByText('ভর্তির তারিখ')).toBeVisible();
        await expectAccessible(page);
        await shot(
            page,
            'enrolment-roll-history',
            `Enrolment of ${STUDENTS[3]}: roll 010 → 011 in the history`,
            ADMIN_ROLE,
        );
    });

    test('an assignment made while the session is a draft grants the instructor nothing yet', async ({ page }) => {
        await apiSignIn(page, HEAD_PHONE, HEAD_PASSWORD);
        await page.goto(sessionAPath);
        await page.getByRole('link', { name: 'শিক্ষকের দায়িত্ব' }).click();
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('শিক্ষকের দায়িত্ব');
        await expect(page.getByText('এখনও কোনো দায়িত্ব দেওয়া হয়নি।')).toBeVisible();
        await expectAccessible(page);

        await page.getByRole('button', { name: 'শিক্ষককে দায়িত্ব দিন' }).click();
        const dialog = page.getByRole('dialog', { name: 'শিক্ষককে দায়িত্ব দিন' });
        await expect(dialog.locator('select[name="membership_id"]')).toContainText(INSTRUCTOR);
        await dialog.locator('select[name="class_section_id"]').selectOption({ label: SECTION_LABEL });
        await dialog.locator('select[name="class_subject_id"]').selectOption({ label: 'গণিত' });
        await expectAccessible(page);
        await dialog.getByRole('button', { name: 'শিক্ষককে দায়িত্ব দিন' }).click();
        await expect(dialog).toBeHidden();
        await expect(page.getByText('দায়িত্ব দেওয়া হয়েছে।')).toBeVisible();

        const row = page.getByRole('row').filter({ hasText: INSTRUCTOR });
        await expect(row).toContainText('গণিত');
        await expect(row).toContainText('পরিকল্পিত');
        await expectAccessible(page);
        await shot(
            page,
            'assignments-planned',
            'Instructor assignments of session A: one planned (draft session)',
            ADMIN_ROLE,
        );

        await apiSignIn(page, INSTRUCTOR_PHONE, INSTRUCTOR_PASSWORD);
        expect((await data(await call(page, 'GET', `/api/v1/institutes/${instituteId}/my-classes`))).classes).toEqual(
            [],
        );
        await page.goto(`/instructor/${instituteId}/classes`);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('আমার ক্লাস');
        await expect(page.getByText('চলতি সেশনে আপনার কোনো ক্লাস নেই।')).toBeVisible();
        await expectAccessible(page);
        await shot(
            page,
            'instructor-my-classes-draft',
            'My classes while the session is a draft: no class',
            INSTRUCTOR_ROLE,
        );
    });

    test('activating session A opens the class to the instructor with a name, roll and status roster', async ({
        page,
    }) => {
        await apiSignIn(page, HEAD_PHONE, HEAD_PASSWORD);
        await page.goto(sessionAPath);
        await page.getByRole('button', { name: 'সেশন চালু করুন' }).click();
        const dialog = page.getByRole('dialog', { name: 'সেশনটি চালু করবেন?' });
        await expectAccessible(page);
        await dialog.getByRole('button', { name: 'সেশন চালু করুন' }).click();
        await expect(dialog).toBeHidden();
        await expect(page.getByText('সেশন চালু হয়েছে।')).toBeVisible();
        await expect(page.getByRole('region', { name: SESSION_A })).toContainText('চলতি');
        await expect(page.getByText('পরিকল্পিত ০, চলতি ৪')).toBeVisible();
        await expect(page.getByRole('button', { name: 'সেশন বন্ধ করুন' })).toBeVisible();
        await expectAccessible(page);
        await shot(page, 'session-a-active', `Session ${SESSION_A} active: four current enrolments`, ADMIN_ROLE);

        await apiSignIn(page, INSTRUCTOR_PHONE, INSTRUCTOR_PASSWORD);
        await page.goto(`/instructor/${instituteId}/classes`);
        const card = page.getByRole('region', { name: 'গণিত' });
        await expect(card).toContainText(CLASS_3);
        await expect(card).toContainText('৪ জন শিক্ষার্থী');
        await expectAccessible(page);
        await shot(
            page,
            'instructor-my-classes-active',
            'My classes after activation: Class 3 ক, Mathematics',
            INSTRUCTOR_ROLE,
        );

        await card.getByRole('link', { name: 'শিক্ষার্থীর তালিকা দেখুন' }).click();
        await expect(page.getByRole('heading', { level: 1 })).toHaveText(`গণিত — শাখা ${SECTION}`);
        rosterPath = new URL(page.url()).pathname;
        assignmentId = rosterPath.split('/').pop() ?? '';
        await expect(page.getByRole('columnheader')).toHaveText(['রোল', 'শিক্ষার্থী', 'অবস্থা']);
        const body = page.locator('tbody tr');
        await expect(body).toHaveCount(4);
        await expect(body.locator('td:first-child')).toHaveText(['007', '011', '012', 'রোল নম্বর নেই']);
        await expect(body.locator('td:last-child')).toHaveText(['চলতি', 'চলতি', 'চলতি', 'চলতি']);
        const content = await page.content();
        for (const student of students) {
            expect(content).not.toContain(student.username);
        }
        await expectAccessible(page);
        await shot(page, 'instructor-roster', 'Instructor roster: name, roll and status only', INSTRUCTOR_ROLE);
    });

    test('the student panel and the guardian child page show the class card', async ({ page }) => {
        await apiSignIn(page, students[0].username, STUDENT_PASSWORD, 'username');
        await page.goto(`/student/${instituteId}`);
        const own = academicCard(page, 'আমার ক্লাস');
        await expect(own).toContainText(CLASS_3);
        await expect(own.getByRole('definition').filter({ hasText: /^ক$/ })).toBeVisible();
        await expect(own.getByRole('definition').filter({ hasText: /^007$/ })).toBeVisible();
        await expect(own).toContainText(SESSION_A);
        await expect(own).toContainText('বিষয়: বাংলা, ইংরেজি, গণিত');
        await expectAccessible(page);
        await shot(
            page,
            'student-class-card',
            `Student panel of ${STUDENTS[0]}: class, section, roll, subjects`,
            'Student',
        );

        await apiSignIn(page, GUARDIAN_PHONE, GUARDIAN_PASSWORD, 'phone');
        await page.goto('/guardian');
        await page.getByRole('link', { name: STUDENTS[0], exact: true }).first().click();
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('সন্তানের তথ্য');
        const child = academicCard(page, 'শ্রেণি ও শাখা');
        await expect(child).toContainText(CLASS_3);
        await expect(child).toContainText('007');
        await expect(child).toContainText(SESSION_A);
        await expectAccessible(page);
        await shot(page, 'guardian-child-card', `Guardian child page of ${STUDENTS[0]}: class card`, 'Guardian');
    });

    test('ending the assignment closes the class and roster on the instructor’s next load', async ({ page }) => {
        await apiSignIn(page, HEAD_PHONE, HEAD_PASSWORD);
        await page.goto(`${sessionAPath}/assignments`);
        const row = page.getByRole('row').filter({ hasText: INSTRUCTOR });
        await expect(row).toContainText('চলতি');
        await row.getByRole('button', { name: 'শেষ করুন' }).click();
        const dialog = page.getByRole('dialog', { name: 'দায়িত্বটি শেষ করবেন?' });
        await dialog.locator('textarea[name="reason"]').fill('ই-টু-ই পরীক্ষায় দায়িত্ব শেষ করা হলো');
        await expectAccessible(page);
        await dialog.getByRole('button', { name: 'সংরক্ষণ করুন' }).click();
        await expect(dialog).toBeHidden();
        await expect(page.getByText('দায়িত্ব শেষ হয়েছে।')).toBeVisible();
        await expect(page.getByText('এখনও কোনো দায়িত্ব দেওয়া হয়নি।')).toBeVisible();
        await page.getByRole('button', { name: 'শেষ হওয়াগুলো দেখুন' }).click();
        await expect(page.getByRole('row').filter({ hasText: INSTRUCTOR })).toContainText('শেষ');
        await expectAccessible(page);
        await shot(page, 'assignments-ended', 'Instructor assignments of session A: the ended one', ADMIN_ROLE);

        await apiSignIn(page, INSTRUCTOR_PHONE, INSTRUCTOR_PASSWORD);
        expect(
            (await call(page, 'GET', `/api/v1/institutes/${instituteId}/my-classes/${assignmentId}/students`)).status(),
        ).toBe(404);
        await page.goto(rosterPath);
        await expect(page.getByText('যা খুঁজছেন তা পাওয়া যায়নি', { exact: false })).toBeVisible();
        await expectAccessible(page);
        await shot(
            page,
            'instructor-roster-closed',
            'Instructor roster after the assignment ended: closed',
            INSTRUCTOR_ROLE,
        );

        await page.goto(`/instructor/${instituteId}/classes`);
        await expect(page.getByText('চলতি সেশনে আপনার কোনো ক্লাস নেই।')).toBeVisible();
    });

    test('an enrolment in draft session B is planned while the student stays in session A', async ({ page }) => {
        await apiSignIn(page, HEAD_PHONE, HEAD_PASSWORD);
        await createSession(page, SESSION_B);
        await expect(page.getByRole('row').filter({ hasText: SESSION_A })).toContainText('চলতি');
        await shot(page, 'sessions-list-a-active-b-draft', 'Sessions list: A active, B draft', ADMIN_ROLE);
        const sessionRow = page.getByRole('row').filter({ hasText: SESSION_A });
        await expectRowActionReachableOnPhone(
            page,
            page.locator('.data-table-wrap').filter({ has: sessionRow }),
            // The status badge inside the last cell, not the whole cell, whose edge is the table's own.
            sessionRow.getByRole('cell').last().locator('.status-badge'),
        );

        await page.getByRole('link', { name: SESSION_B, exact: true }).click();
        await expect(page.getByRole('heading', { level: 1 })).toHaveText(SESSION_B);
        const sessionBPath = new URL(page.url()).pathname;
        await addClass3(page);
        await addSection(page, SECTION);

        await page.goto(`${sessionBPath}/unenrolled`);
        for (const name of STUDENTS) {
            await expect(page.getByRole('row').filter({ hasText: name })).toContainText('এই প্রতিষ্ঠানে ভর্তি আছে');
        }
        await expectAccessible(page);
        await shot(
            page,
            'unenrolled-session-b',
            'Unenrolled students of session B (current enrolment: in this institute)',
            ADMIN_ROLE,
        );

        await enrol(page, STUDENTS[0], '001');
        await expect(page.getByRole('row').filter({ hasText: STUDENTS[0] })).toHaveCount(0);

        await page.goto(sessionBPath);
        await expect(page.getByRole('region', { name: SESSION_B })).toContainText('খসড়া');
        await expect(page.getByText('পরিকল্পিত ১, চলতি ০')).toBeVisible();
        await expectAccessible(page);
        await shot(
            page,
            'session-b-draft-planned',
            `Session ${SESSION_B} (draft) with one planned enrolment`,
            ADMIN_ROLE,
        );

        await page.getByRole('link', { name: CLASS_3, exact: true }).click();
        await page.getByRole('link', { name: SECTION, exact: true }).click();
        const planned = page.getByRole('row').filter({ hasText: STUDENTS[0] });
        await expect(planned).toContainText('পরিকল্পিত');
        await expect(planned.getByRole('cell', { name: '001', exact: true })).toBeVisible();
        await expectAccessible(page);
        await shot(page, 'section-b-roster-planned', 'Section ক roster of session B: a planned enrolment', ADMIN_ROLE);

        await apiSignIn(page, students[0].username, STUDENT_PASSWORD, 'username');
        await page.goto(`/student/${instituteId}`);
        const own = academicCard(page, 'আমার ক্লাস');
        await expect(own.getByRole('definition').filter({ hasText: /^007$/ })).toBeVisible();
        await expect(own.getByRole('definition').filter({ hasText: SESSION_A })).toBeVisible();
        // Session B is only planned: it is listed as upcoming, never as the current class or as history.
        await expect(own.getByRole('definition').filter({ hasText: SESSION_B })).toHaveCount(0);
        await expect(own.getByRole('heading', { name: 'আসন্ন ভর্তি' })).toBeVisible();
        await expect(own.getByRole('listitem').filter({ hasText: SESSION_B })).toContainText('পরিকল্পিত');
        await expect(own.getByRole('heading', { name: 'আগের ভর্তি' })).toHaveCount(0);
        await expectAccessible(page);
        await shot(
            page,
            'student-card-still-session-a',
            'Student panel: still session A while B is planned',
            'Student',
        );
    });

    test('closing session A completes its enrolments and refuses further edits', async ({ page }) => {
        await apiSignIn(page, HEAD_PHONE, HEAD_PASSWORD);
        await page.goto(sessionAPath);
        await page.getByRole('button', { name: 'সেশন বন্ধ করুন' }).click();
        const dialog = page.getByRole('dialog', { name: 'সেশনটি বন্ধ করবেন?' });
        await expect(dialog).toContainText('এটি ফেরানো যায় না।');
        await expectAccessible(page);
        await dialog.getByRole('button', { name: 'সেশন বন্ধ করুন' }).click();
        await expect(dialog).toBeHidden();
        await expect(page.getByText('সেশন বন্ধ হয়েছে।')).toBeVisible();
        await expect(page.getByRole('region', { name: SESSION_A })).toContainText('বন্ধ');
        await expect(page.getByRole('button', { name: 'সেশন বন্ধ করুন' })).toHaveCount(0);
        await expect(page.getByRole('button', { name: 'সেশন চালু করুন' })).toHaveCount(0);
        await expect(page.getByRole('button', { name: 'শ্রেণি যোগ করুন' })).toHaveCount(0);
        await expectAccessible(page);
        await shot(page, 'session-a-closed', `Session ${SESSION_A} closed`, ADMIN_ROLE);

        await page.goto(sectionAPath);
        await expect(page.getByText('এই শাখায় এখনও কোনো শিক্ষার্থী নেই।')).toBeVisible();
        await page.getByRole('button', { name: 'আগের ভর্তি' }).click();
        const rows = page.locator('tbody tr');
        await expect(rows).toHaveCount(4);
        await expect(rows.locator('td:nth-child(3)')).toHaveText(['সম্পন্ন', 'সম্পন্ন', 'সম্পন্ন', 'সম্পন্ন']);
        await expect(page.getByRole('button', { name: 'রোল বদলান' })).toHaveCount(0);
        // A closed session offers no new enrolment either.
        await expect(page.getByRole('link', { name: 'শিক্ষার্থী ভর্তি করুন' })).toHaveCount(0);
        await expectAccessible(page);
        await shot(
            page,
            'section-a-completed',
            'Section ক of the closed session: completed enrolments, no edits',
            ADMIN_ROLE,
        );

        const sectionId = sectionAPath.split('/').pop() ?? '';
        const ended = await data(
            await call(
                page,
                'GET',
                `/api/v1/institutes/${instituteId}/class-sections/${sectionId}/enrollments?status=ended`,
            ),
        );
        const refused = await call(page, 'PATCH', `/api/v1/institutes/${instituteId}/enrollments/${ended[0].id}`, {
            roll_number: '099',
            version: ended[0].version,
        });
        expect(refused.status()).toBe(409);
        expect(['academic_session.closed', 'enrollment.invalid_transition']).toContain((await refused.json()).code);

        const sessionId = sessionAPath.split('/').pop() ?? '';
        const closed = await data(
            await call(page, 'GET', `/api/v1/institutes/${instituteId}/academic-sessions/${sessionId}`),
        );
        expect(closed.status).toBe('closed');
        const addSectionRefused = await call(
            page,
            'POST',
            `/api/v1/institutes/${instituteId}/session-classes/${closed.classes[0].id}/sections`,
            { name: 'গ' },
        );
        expect(addSectionRefused.status()).toBe(409);
        expect(['academic_session.closed', 'academic_session.invalid_transition']).toContain(
            (await addSectionRefused.json()).code,
        );
    });
});
