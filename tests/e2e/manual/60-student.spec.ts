import { expect, type Page } from '@playwright/test';

import { bn } from '../support/learning';
import { BANK_QUESTIONS, rightText } from '../support/mistakes';
import { enter, onlyForHelpScreenshots, open, shotTest } from './support/run';
import { type Account, CALM_CHILD, loadWorld, PASSWORDS, saveWorld, TITLES } from './support/world';

/**
 * The user manual's screenshots, 7 of 9: the Student's guide. The example
 * child (roll 1 of Class 3 ক) opens lesson C and plays it in order: the
 * choice of how to watch, a slide, the first question, a gentle mistake and
 * the matching game; then the rewards, the practice offer and a class check.
 * Every screen also on a phone, where most children learn.
 */
onlyForHelpScreenshots();

/** A lesson screen: the page itself, without the menu beside it (on a desktop) or above it (on a phone). */
const lessonArea = (page: Page) => page.locator('#panel-main');

/** The example child (roll 1), or another child of section ক by index. */
function child(index = 0): Account {
    const learner = loadWorld().children[index]!;

    return { name: learner.name, identifier: learner.username, password: PASSWORDS.learner, mode: 'username' };
}

const learn = (path = '') => `/student/${loadWorld().institute.id}/learn${path}`;

async function openRun(page: Page): Promise<void> {
    const run = loadWorld().runC;
    expect(run, 'the lesson was opened by "student-player-start"').toBeTruthy();
    await page.goto(learn(`/runs/${run}`));
    await expect(page.getByTestId('lesson-player')).toBeVisible();
}

/** Brings the run to its check questions (the first round), as “Got it? Then show me” does. */
async function toQuestions(page: Page): Promise<void> {
    await openRun(page);
    const player = page.getByTestId('lesson-player');

    if ((await player.getAttribute('data-stage')) === 'explaining') {
        await page.getByTestId('slide-start-manual').click();
        await page.getByTestId('show-me').click();
    }

    await expect(player).toHaveAttribute('data-stage', 'checking');
    await expect(page.getByTestId('check-question')).toBeVisible();
}

/** A child whose learning is steady: the learn home with the class's subjects. */
shotTest({
    id: 'student-learn-home',
    phone: true,
    stage: async (page, lang) => {
        await enter(page, child(CALM_CHILD), lang);
        await open(page, learn());
        await expect(page.getByTestId('reward-summary')).toBeVisible();
    },
    snap: '#panel-main section, #panel-main .panel-card',
});

shotTest({
    id: 'student-subject',
    phone: true,
    stage: async (page, lang) => {
        await enter(page, child(CALM_CHILD), lang);
        await open(page, learn(`/subjects/${loadWorld().subjects.bangla}`));
    },
    // The search box and the first parts of the book, ending below a whole chapter or topic.
    snap: '.library-chapter, .library-topic',
});

shotTest({
    id: 'student-player-start',
    phone: true,
    stage: async (page, lang) => {
        const world = loadWorld();
        await enter(page, child(), lang);
        await open(page, learn(`/subjects/${world.subjects.bangla}`));
        await page.getByRole('link', { name: TITLES.lessonC }).first().click();
        await expect(page).toHaveURL(/\/learn\/runs\/[0-9a-z]{26}$/i);
        await expect(page.getByTestId('slide-player')).toHaveAttribute('data-state', 'choosing');
        world.runC = new URL(page.url()).pathname.split('/').pop()!;
        saveWorld(world);
    },
    region: lessonArea,
});

shotTest({
    id: 'student-player',
    phone: true,
    stage: async (page, lang) => {
        await enter(page, child(), lang);
        await openRun(page);
        await page.getByTestId('slide-start-manual').click();
        await expect(page.getByTestId('slide-player')).toHaveAttribute('data-slide', '1');
    },
});

shotTest({
    id: 'student-check-question',
    phone: true,
    stage: async (page, lang) => {
        await enter(page, child(), lang);
        await toQuestions(page);
        await expect(page.getByTestId('check-question')).toHaveAttribute('data-type', 'choice');
    },
    region: lessonArea,
});

/** A wrong answer: the gentle reason, never the right answer (shown once, so the language is switched in the page). */
shotTest({
    id: 'student-feedback',
    phone: true,
    switchInPage: true,
    stage: async (page, lang) => {
        await enter(page, child(), lang);
        await toQuestions(page);
        const question = page.getByTestId('check-question');

        if ((await page.getByTestId('answer-feedback').count()) === 0) {
            await expect(question).toHaveAttribute('data-type', 'choice');
            await question.getByTestId('game-choice').getByRole('radio', { name: 'রক্ত', exact: true }).check();
            await question.getByTestId('check-submit').click();
        }

        await expect(page.getByTestId('answer-feedback')).toBeVisible();
    },
    region: lessonArea,
});

/** The matching game, the pairs chosen and not yet checked. */
shotTest({
    id: 'student-match-game',
    phone: true,
    stage: async (page, lang) => {
        await enter(page, child(), lang);
        await toQuestions(page);
        const next = page.getByTestId('next-question');

        if (await next.isVisible()) {
            await next.click();
        }

        const question = page.getByTestId('check-question');
        await expect(question).toHaveAttribute('data-type', 'match');
        const pairs: Record<string, string> = { ক্ষ: 'পক্ষী', ক্ত: 'রক্ত', স্ত: 'রাস্তা' };
        const groups = question.locator('fieldset.learn-match__group');
        await expect(groups).toHaveCount(3);

        for (let index = 0; index < 2; index++) {
            const legend = ((await groups.nth(index).locator('legend').textContent()) ?? '').trim();
            const left = Object.keys(pairs).find((key) => legend.includes(key))!;
            await groups.nth(index).getByRole('radio', { name: pairs[left], exact: true }).check();
        }
    },
    region: lessonArea,
});

shotTest({
    id: 'student-rewards',
    phone: true,
    stage: async (page, lang) => {
        await enter(page, child(), lang);
        await open(page, learn('/rewards'));
    },
    // Ends below the last whole row of badges.
    snap: '.badge-grid__item, .panel-card',
});

shotTest({
    id: 'student-practice-offer',
    phone: true,
    stage: async (page, lang) => {
        await enter(page, child(), lang);
        await open(page, learn());
        await expect(page.getByTestId('learn-practice').getByTestId('practice-offer')).toBeVisible();
    },
    region: (page) => page.getByTestId('learn-practice'),
});

/** A class check on the phone: the first question with an answer chosen, before “Answer”. */
shotTest({
    id: 'student-class-check',
    phone: true,
    stage: async (page, lang) => {
        const world = loadWorld();
        await enter(page, child(), lang);
        await open(page, `/student/${world.institute.id}/assessments/${world.checks.inApp}`);
        const start = page.getByTestId('check-start');
        await expect(start.or(page.getByTestId('attempt-player'))).toBeVisible();

        if (await start.isVisible()) {
            await start.click();
        }

        const form = page.getByTestId('attempt-player').getByTestId('attempt-question');
        await expect(form).toBeVisible();
        // The child picks the right answer of the question on screen (a bank question, found by its words).
        const squash = (text: string) => text.replace(/\s+/g, '');
        const legend = squash((await form.locator('legend').first().textContent()) ?? '');
        const question = BANK_QUESTIONS.find((entry) => legend.includes(squash(entry.prompt.split('___')[0]!)));

        if (question?.type === 'number') {
            await form.getByRole('textbox').first().fill(bn(question.answer));
        } else if (question?.type === 'choice' || question?.type === 'blank') {
            await form.getByRole('radio', { name: rightText(question), exact: true }).check();
        } else {
            await form.getByRole('radio').first().check();
        }
    },
});
