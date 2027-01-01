import { expect, test } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { admin, createEvent, fixture, login, unique } from '../helpers';

const photo = (name: string) => ({ name, mimeType: 'image/jpeg', buffer: readFileSync(fixture('photo.jpg')) });

let uuid: string;
let eventName: string;

test.beforeAll(async ({ browser }) => {
  const page = await browser.newPage();
  await login(page, admin.email, admin.password);
  eventName = `Handy-Party ${unique()}`;
  uuid = await createEvent(page, eventName);
  await page.goto(`/manage_event.php?event=${uuid}`);
  await page.locator('#drink-template').selectOption('Helles');
  await page.locator('#add-drink').getByRole('button').click();
  await expect(page.locator('.msg.success')).toHaveText('Getränk hinzugefügt!');
  await page.getByLabel('Name des neuen Teams').fill('Die Durstigen');
  await page.getByRole('button', { name: 'Team anlegen' }).click();
  await page.close();
});

test.describe('guest upload page (phone)', () => {
  test('guest uploads a photo from the gallery picker', async ({ page }) => {
    await page.goto(`/index.php?event=${uuid}`);
    await expect(page.getByRole('heading', { name: eventName })).toBeVisible();

    await page.locator('#uploader-name').fill('Lena <3');
    await page.locator('#inp-gal').setInputFiles(fixture('photo.jpg')); // uploads right away
    await expect(page.locator('#upload-status')).toHaveText('Bild ist auf der Leinwand! 🥳');
    await expect(page.locator('#upload-status')).toHaveClass(/success/);
    await expect(page.locator('#uploader-name')).toHaveValue('Lena <3'); // remembered on the device
  });

  test('several photos can be selected and are uploaded one by one', async ({ page }) => {
    await page.goto(`/index.php?event=${uuid}`);
    await page.locator('#uploader-name').fill('Multi');
    await page.locator('#inp-gal').setInputFiles([photo('a.jpg'), photo('b.jpg'), photo('c.jpg')]);

    await expect(page.locator('#upload-status')).toHaveText('3 Bilder sind auf der Leinwand! 🥳');
    await expect(page.locator('#upload-bar')).toHaveAttribute('style', /width: 100%/);
    await expect(page.locator('#upload-retry')).toBeHidden();
  });

  test('failed photos are listed and can be retried, the others are uploaded', async ({ page }) => {
    await page.goto(`/index.php?event=${uuid}`);
    await page.locator('#inp-gal').setInputFiles([
      photo('ok-1.jpg'),
      { name: 'kaputt.jpg', mimeType: 'image/jpeg', buffer: readFileSync(fixture('disguised.jpg')) },
      photo('ok-2.jpg'),
    ]);

    await expect(page.locator('#upload-status')).toHaveText('2 von 3 Bildern hochgeladen, 1 fehlgeschlagen.');
    await expect(page.locator('#upload-status')).toHaveClass(/error/);
    await expect(page.locator('#upload-errors li')).toHaveText([/kaputt\.jpg: .*kein gültiges Bild/]);

    await page.getByRole('button', { name: /Fehlgeschlagene erneut hochladen/ }).click();
    await expect(page.locator('#upload-status')).toHaveText('0 von 1 Bildern hochgeladen, 1 fehlgeschlagen.');
    await expect(page.locator('#upload-errors li')).toHaveCount(1);
  });

  test('at most 30 photos are uploaded per selection', async ({ page }) => {
    test.slow();
    await page.goto(`/index.php?event=${uuid}`);
    const files = Array.from({ length: 32 }, (_, i) => photo(`bulk-${i}.jpg`));
    await page.locator('#inp-gal').setInputFiles(files);

    await expect(page.locator('#upload-status')).toHaveText(
      '30 Bilder sind auf der Leinwand! 🥳 2 weitere wurden nicht hochgeladen (max. 30 pro Auswahl).',
      { timeout: 90_000 },
    );
  });

  test('camera upload still works as a single photo', async ({ page }) => {
    await page.goto(`/index.php?event=${uuid}`);
    await page.locator('#inp-cam').setInputFiles(fixture('photo.jpg')); // classic form post
    await expect(page.locator('.container > .msg.success')).toContainText('Bild ist auf der Leinwand');
  });

  test('guest can send an emoji reaction', async ({ page }) => {
    await page.goto(`/index.php?event=${uuid}`);
    const response = page.waitForResponse((r) => r.url().includes('reaction_api.php?action=send'));
    await page.getByRole('button', { name: '🔥' }).click();
    expect(await (await response).json()).toEqual({ status: 'ok' });
  });

  test('unknown events show an error instead of an upload form', async ({ page }) => {
    const res = await page.goto('/index.php?event=00000000-0000-4000-8000-000000000000');
    expect(res?.status()).toBe(404);
    await expect(page.locator('#inp-gal')).toHaveCount(0);
  });
});

test.describe('drink mode (phone)', () => {
  test('a tab bar at the bottom switches between photos, drinks, "Mein Pegel" and the ranking', async ({ page }) => {
    await page.goto(`/index.php?event=${uuid}`);
    const tabs = page.locator('.tabbar');
    await expect(tabs.getByRole('link')).toHaveText(['Fotos', 'Trinken', 'Pegel', 'Rangliste']);

    await tabs.getByRole('link', { name: 'Trinken' }).click();
    await expect(page.getByRole('heading', { name: 'Was trinkst du?' })).toBeVisible();
    await expect(tabs.getByRole('link', { name: 'Trinken' })).toHaveAttribute('aria-current', 'page');
    await tabs.getByRole('link', { name: 'Fotos' }).click();
    await expect(page.getByRole('heading', { name: eventName })).toBeVisible();

    await tabs.getByRole('link', { name: 'Pegel', exact: true }).click();
    await expect(page).toHaveURL(/pegel\.php/);
    await expect(page.locator('#bac-sub')).toBeVisible();
    await tabs.getByRole('link', { name: 'Rangliste' }).click();
    await expect(page.getByRole('heading', { name: 'Rangliste' })).toBeVisible();
    await expect(page.locator('#bac-sub')).toBeHidden();
  });

  test('guest checks in a drink for themselves and as a round for a friend', async ({ page, request }) => {
    // a friend who is already at the party
    const friend = `dev_friend_${unique()}`;
    await request.post(`/drink_api.php?action=profile&event=${uuid}`, { multipart: { device_uuid: friend, name: 'Freundin' } });

    await page.goto(`/index.php?event=${uuid}#drink`);
    await page.locator('#uploader-name').fill('Sepp');
    await page.getByRole('button', { name: 'Helles einchecken' }).click();
    await expect(page.locator('#ci-title')).toHaveText('Helles');
    await expect(page.locator('#ci-ml-out')).toHaveText('500 ml');

    await page.getByRole('button', { name: /Maß/ }).click();
    await expect(page.locator('#ci-ml-out')).toHaveText('1 l');
    await page.locator('#ci-people').getByRole('button', { name: 'Freundin' }).click();
    await page.getByRole('button', { name: 'Ohne Foto' }).click();
    await expect(page.locator('#guest-toast')).toHaveText('Prost! 🍻 Runde für dich und 1 weitere eingecheckt.');

    const state = await request.post(`/drink_api.php?action=state&event=${uuid}`, { multipart: { device_uuid: friend } });
    const body = await state.json();
    expect(body.history).toHaveLength(1);
    expect(body.history[0]).toMatchObject({ drink: 'Helles', volume_ml: 1000, from: 'Sepp' });
  });

  test('"Mein Pegel" shows the estimate, history, badges and lets the guest join a team', async ({ page }) => {
    await page.goto(`/index.php?event=${uuid}#drink`);
    await page.locator('#uploader-name').fill('Pegel-Paul');
    await page.getByRole('button', { name: 'Helles einchecken' }).click();
    await page.getByRole('button', { name: 'Ohne Foto' }).click();
    await expect(page.locator('#guest-toast')).toContainText('Prost!');

    await page.locator('.tabbar').getByRole('link', { name: 'Pegel', exact: true }).click();
    await expect(page.locator('#bac-sub')).toContainText('Höchstwert');
    await expect(page.locator('#t-sober')).toContainText('Uhr');
    await expect(page.locator('#history li')).toHaveCount(1);
    await expect(page.locator('#history li').first()).toContainText('Helles');
    await expect(page.locator('#chart path')).not.toHaveCount(0);
    await expect(page.locator('.badge.earned').filter({ hasText: 'Erste Runde' })).toBeVisible();

    await page.locator('#p-team').selectOption({ label: 'Die Durstigen (0)' });
    await expect(page.locator('#guest-toast')).toHaveText('Willkommen im Team! 🤝');
    await page.locator('.tabbar').getByRole('link', { name: 'Rangliste' }).click();
    await page.getByRole('tab', { name: 'Teams' }).click();
    await expect(page.locator('#board .rank-row.me')).toContainText('Die Durstigen');

    await page.locator('.tabbar').getByRole('link', { name: 'Pegel', exact: true }).click();
    await page.getByRole('button', { name: /Eintrag ändern/ }).click();
    page.once('dialog', (dialog) => dialog.accept());
    await page.getByRole('button', { name: 'Eintrag löschen' }).click();
    await expect(page.locator('#history')).toContainText('Hier erscheinen deine Getränke.');
  });

  test('a check-in can be corrected afterwards and the calculation is explained', async ({ page }) => {
    await page.goto(`/index.php?event=${uuid}#drink`);
    await page.locator('#uploader-name').fill('Korrektur-Kai');
    await page.getByRole('button', { name: 'Helles einchecken' }).click();
    // alcohol in 0.1 steps
    await page.getByRole('button', { name: '0,1 % mehr' }).click();
    await expect(page.locator('#ci-abv-out')).toHaveText('5,1 %');
    await page.getByRole('button', { name: 'Ohne Foto' }).click();
    await expect(page.locator('#guest-toast')).toContainText('Prost!');

    await page.goto(`/pegel.php?event=${uuid}`);
    await expect(page.locator('#profile-warning')).toBeVisible();
    await expect(page.locator('#bac-basis')).toContainText('75 kg · männlich (Standardwerte)');
    await page.getByText('So rechnen wir').click();
    await expect(page.locator('#c-water')).toHaveText('75 kg × 0,68 = 51 l');

    await expect(page.locator('#history li').first()).toContainText('500 ml · 5,1 %');
    await page.getByRole('button', { name: /Eintrag ändern/ }).click();
    await page.locator('#e-ml').fill('330');
    await page.getByRole('button', { name: '0,1 % weniger' }).click();
    await page.getByRole('button', { name: 'Speichern' }).click();
    await expect(page.locator('#guest-toast')).toHaveText('Gespeichert ✅');
    await expect(page.locator('#history li').first()).toContainText('330 ml · 5 %');

    await page.locator('#p-weight').fill('60');
    await page.locator('#p-weight').dispatchEvent('change');
    await expect(page.locator('#profile-warning')).toBeHidden();
  });

  test('a guest stays the same person after renaming and in another browser', async ({ page, browser }) => {
    await page.goto(`/index.php?event=${uuid}#drink`);
    await page.locator('#uploader-name').fill('Geräte-Gabi');
    await page.getByRole('button', { name: 'Helles einchecken' }).click();
    await page.getByRole('button', { name: 'Ohne Foto' }).click();
    await expect(page.locator('#guest-toast')).toContainText('Prost!');

    // renaming keeps the drinks with the device (the field stays open until Enter)
    await page.locator('#uploader-name').fill('Gabi');
    const saved = page.waitForResponse((r) => r.url().includes('action=profile'));
    await page.locator('#uploader-name').press('Enter');
    await saved;
    await page.goto(`/pegel.php?event=${uuid}#rangliste`);
    await expect(page.locator('#board .rank-row.me')).toContainText('Gabi');
    await expect(page.locator('#board .rank-row.me')).toContainText('1 Getränk');
    await expect(page.locator('#board')).not.toContainText('Geräte-Gabi');

    await page.goto(`/pegel.php?event=${uuid}#profile`);
    await page.getByRole('button', { name: 'Code anzeigen' }).click();
    await expect(page.locator('#link-code')).toHaveText(/^[A-Z2-9]{4}-[A-Z2-9]{4}$/);
    const code = (await page.locator('#link-code').textContent())!;

    // a second browser (fresh storage) continues as the same person with the code
    const other = await browser.newContext({ baseURL: test.info().project.use.baseURL });
    const page2 = await other.newPage();
    await page2.goto(`/index.php?event=${uuid}#drink`);
    await page2.getByRole('button', { name: 'Schon dabei? Mit Code weitermachen' }).click();
    await page2.getByLabel('Code vom anderen Gerät').fill(code.toLowerCase());
    await page2.getByRole('button', { name: 'Weiter' }).click();
    await expect(page2.locator('#guest-toast')).toHaveText('Willkommen zurück, Gabi!');
    await expect(page2.locator('#name-pill-text')).toHaveText('Gabi');
    await page2.goto(`/pegel.php?event=${uuid}`);
    await expect(page2.locator('#history li')).toHaveCount(1);

    // single use
    const page3 = await other.newPage();
    const again = await page3.request.post(`/drink_api.php?action=link_device&event=${uuid}`, { multipart: { device_uuid: 'dev_third_browser', code } });
    expect(again.status()).toBe(400);
    await other.close();
  });

  test('the round picker lists everybody once and not myself', async ({ page, request }) => {
    const name = `Doppel-${unique()}`;
    for (const device of [`dev_dup1_${unique()}`, `dev_dup2_${unique()}`]) {
      await request.post(`/drink_api.php?action=profile&event=${uuid}`, { multipart: { device_uuid: device, name } });
    }
    // me under my name on another phone
    await request.post(`/drink_api.php?action=profile&event=${uuid}`, { multipart: { device_uuid: `dev_me2_${unique()}`, name: 'Runden-Rita' } });

    await page.goto(`/index.php?event=${uuid}#drink`);
    await page.locator('#uploader-name').fill('Runden-Rita');
    await page.getByRole('button', { name: 'Helles einchecken' }).click();
    await expect(page.locator('#ci-people').getByRole('button', { name })).toHaveCount(1);
    await expect(page.locator('#ci-people').getByRole('button', { name: 'Runden-Rita' })).toHaveCount(0);
    await expect(page.locator('#ci-people').getByRole('button', { name: 'Ich' })).toHaveCount(1);
  });

  test('the evening can be exported as a story image', async ({ page }) => {
    await page.goto(`/index.php?event=${uuid}#drink`);
    await page.locator('#uploader-name').fill('Story-Steffi');
    await page.getByRole('button', { name: 'Helles einchecken' }).click();
    await page.getByRole('button', { name: 'Ohne Foto' }).click();
    await expect(page.locator('#guest-toast')).toContainText('Prost!');

    await page.goto(`/story.php?event=${uuid}`);
    await expect.poll(() => page.locator('#story').evaluate((c: HTMLCanvasElement) => c.toDataURL().length)).toBeGreaterThan(50_000);
    const [download] = await Promise.all([page.waitForEvent('download'), page.getByRole('button', { name: '⬇️ Bild speichern' }).click()]);
    expect(download.suggestedFilename()).toBe('mein-abend.png');
  });

  test('check-ins need a name and a known drink', async ({ request }) => {
    const res = await request.post(`/drink_api.php?action=checkin&event=${uuid}`, { multipart: { device_uuid: 'dev_noname_1', drink_id: '1' } });
    expect(res.status()).toBe(400);
    const bad = await request.post(`/drink_api.php?action=checkin&event=${uuid}`, { multipart: { device_uuid: 'dev_noname_1', name: 'X', drink_id: '999999' } });
    expect(bad.status()).toBe(400);
    expect((await request.get(`/drink_api.php?action=state&event=${uuid}`)).status()).toBe(405);
  });
});
