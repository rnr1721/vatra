// Uses the board as people do, in a real browser and against a real Vatra that has just been started:
//   ./start > access.json &   node frontend/tests/board.mjs access.json
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { chromium } from 'playwright-core'

const access = JSON.parse(readFileSync(process.argv[2], 'utf8').split('\n')[0])
const site = access.api.replace('/api/v1', '')
async function api(token, method, path, body) {
  const response = await fetch(access.api + path, { method, headers: { Authorization: 'Bearer ' + token }, body: body && JSON.stringify(body) })
  assert.ok(response.ok, `${method} ${path}: ${response.status} ${response.ok ? '' : await response.text()}`)
  return response.status === 204 ? null : response.json()
}
const browser = await chromium.launch({ channel: 'chrome' })
const problems = []
async function window_(token, options = {}) {
  const context = await browser.newContext({ locale: 'en-US', viewport: { width: 1300, height: 900 }, ...options })
  if (token) await context.addInitScript((t) => localStorage.setItem('vatra.token', t), token)
  const page = await context.newPage()
  page.setDefaultTimeout(12000)
  page.on('pageerror', (e) => problems.push(String(e)))
  page.on('console', (m) => { if (m.type() === 'error' && !/status of (401|403|409|422)|ERR_INTERNET_DISCONNECTED/.test(m.text())) problems.push(m.text()) })
  await page.goto(site)
  return page
}
const column = (page, name) => page.locator('.columns > section').filter({ has: page.locator('h2', { hasText: name }) })
const step = (text) => console.log('  ' + text)

// Someone comes for the first time
const owner = await window_(null)
await owner.getByLabel('Token').fill('vatra_wrong')
await owner.getByRole('button', { name: 'Sign in' }).click()
await owner.getByText('This token does not work').waitFor()
await owner.getByLabel('Token').fill(access.token)
await owner.getByRole('button', { name: 'Sign in' }).click()
await owner.getByText('You are not in any project yet').waitFor()
await owner.getByRole('button', { name: 'Create project' }).click()
await owner.getByLabel('Name').fill('Bike shop')
assert.equal(await owner.getByLabel('Short key').inputValue(), 'BIKE')
await owner.getByRole('dialog').getByRole('button', { name: 'Create project' }).click()
await owner.getByRole('heading', { name: 'Bike shop' }).waitFor()
step('signs in and creates a project')

// Someone else joins by an invitation and gets a place in the project
const code = (await api(access.token, 'POST', `/workspaces/${access.workspace.id}/invitations`, {})).code
const ada = await window_(null)
await ada.getByRole('button', { name: 'I have an invitation' }).click()
await ada.getByLabel('Invitation code').fill(code)
await ada.getByLabel('Your name').fill('Ada')
await ada.getByRole('button', { name: 'Join' }).click()
const adaToken = await ada.getByLabel('This is your token').inputValue()
await ada.getByRole('button', { name: 'I have saved it' }).click()
await ada.getByText('You are not in any project yet').waitFor()
const project = (await api(access.token, 'GET', '/projects')).items[0].id
const roles = Object.fromEntries((await api(access.token, 'GET', `/projects/${project}/roles`)).items.map((r) => [r.name, r.id]))
const adaId = (await api(adaToken, 'GET', '/me')).id
await api(access.token, 'PUT', `/projects/${project}/members/${adaId}`, { role_ids: [roles.Contributor] })
const reviewer = (await api(access.token, 'POST', `/projects/${project}/roles`, { name: 'Reviewer', permissions: [] })).id
await api(access.token, 'PUT', `/projects/${project}/members/${access.actor.id}`, { role_ids: [roles.Owner, reviewer] })
await api(access.token, 'POST', `/projects/${project}/rules`, { name: 'Review', effect: 'approval', approver_role_id: reviewer, by_role_ids: [roles.Contributor], becomes: { status_class: 'done' } })
await ada.reload()
await ada.getByRole('heading', { name: 'Bike shop' }).waitFor()
step('joins by an invitation')

// A task appears in the other window by itself, and dangerous text stays a text
const nasty = 'Pay by card <img src=x onerror=alert(1)>'
await column(owner, 'To do').getByRole('button', { name: 'New task' }).click()
await owner.getByPlaceholder('What has to be done').fill(nasty)
await owner.keyboard.press('Enter')
await column(ada, 'To do').getByText(nasty).waitFor()
assert.equal(await ada.locator('.task img').count(), 0)
step('sees a new task without reloading')

// Dragging, then a rule
await column(ada, 'To do').locator('.task').dragTo(column(ada, 'In progress'))
await column(ada, 'In progress').getByText(nasty).waitFor()
await column(owner, 'In progress').getByText(nasty).waitFor()
await column(ada, 'In progress').locator('.task').dragTo(column(ada, 'Done'))
await ada.getByText('Sent for approval').waitFor()
await column(ada, 'In progress').getByText('Waits for approval').waitFor()
assert.equal(await ada.locator('.lit').count(), 0, 'nothing is lit for someone nobody waits for')
await owner.locator('.fireside.lit').getByText('Ada asks for your approval').waitFor()
await owner.locator('.fireside').getByRole('button', { name: 'Reject' }).click()
await owner.getByLabel('Why not?').fill('Where are the tests?')
await owner.getByRole('button', { name: 'Reject with this reason' }).click()
await owner.getByText('Nobody is waiting for you.').waitFor()
const refusal = ada.locator('.news li').filter({ hasText: 'rejected your change' })
await refusal.getByText('Where are the tests?').waitFor()
step('is refused with a reason')

// The task itself
await refusal.locator('.item').click()
const panel = ada.locator('.panel')
await panel.getByRole('button', { name: 'Add a description' }).click()
await panel.getByLabel('Description').fill('Step one\nStep two')
await panel.getByRole('button', { name: 'Save' }).click()
await panel.getByText('Step two').waitFor()
await panel.getByLabel('Priority').selectOption('High')
await panel.getByLabel('Estimate').fill('2.5')
await panel.getByLabel('Tags').fill('Money, bank , money')
await panel.getByLabel('Tags').blur()
await panel.getByLabel('Due date').fill('2020-01-02')
await panel.getByLabel('Due date').blur()
await column(ada, 'In progress').getByText('overdue since').waitFor()
await panel.getByPlaceholder('Add a subtask').fill('Write tests')
await ada.keyboard.press('Enter')
await panel.locator('.subtasks').getByText('Write tests').waitFor()
await panel.getByPlaceholder('Write a comment').fill('Tests are ready, look please')
await panel.getByRole('checkbox', { name: 'Owner' }).check()
await panel.getByRole('button', { name: 'Send' }).click()
await owner.locator('.news').getByText('Ada mentioned you').waitFor()
const [task] = (await api(adaToken, 'GET', `/projects/${project}/tasks?number=1`)).items
assert.deepEqual([task.fields.priority, task.fields.estimate, task.fields.tags, task.fields.due_date], ['High', 2.5, ['money', 'bank'], '2020-01-02'])
step('fills in a task, splits it and calls someone')

// From words to a decision
await panel.locator('.talk').getByRole('button', { name: 'Write down a decision' }).click()
await panel.getByLabel('What is decided').fill('No release without tests')
await panel.getByLabel('Why', { exact: true }).fill('We were burnt')
await panel.getByRole('button', { name: 'Propose' }).click()
await owner.locator('.fireside').getByText('No release without tests').waitFor()
await owner.locator('.fireside').getByRole('button', { name: 'Accept' }).click()
await owner.getByText('Nobody is waiting for you.').waitFor()
await panel.locator('.decisions li:not(.proposed)').getByText('No release without tests').waitFor()
step('turns a comment into a decision')

// Two people change one task at the same moment
await owner.locator('.news .item').first().click()
const mine = owner.locator('.panel')
await mine.getByRole('heading', { level: 1 }).getByRole('button').click()
await owner.getByLabel('Title').fill('Card payments')
await panel.getByLabel('Tags').fill('still typing')
const latest = await api(adaToken, 'GET', '/tasks/' + task.id)
await api(access.token, 'PATCH', '/tasks/' + task.id, { version: latest.version, title: 'Pay by card' })
await panel.getByLabel('Estimate').evaluate((e) => { e.value = '4'; e.dispatchEvent(new Event('input')); e.dispatchEvent(new Event('change')) })
await column(ada, 'In progress').getByText('Pay by card', { exact: true }).waitFor()
await ada.waitForTimeout(700)
assert.equal(await panel.getByLabel('Tags').inputValue(), 'still typing', 'a change by someone else does not wipe what is being typed')
await panel.getByLabel('Tags').fill('money')
await panel.getByLabel('Tags').blur()
await mine.getByRole('button', { name: 'Save' }).click()
await owner.getByText('Someone changed this task a moment ago').waitFor()
assert.equal(await owner.getByLabel('Title').inputValue(), 'Card payments', 'and neither does a conflict')
const both = await api(access.token, 'GET', '/tasks/' + task.id)
assert.deepEqual([both.title, both.fields.estimate], ['Pay by card', 4], 'changes of different parts live together')
assert.equal(await ada.getByText('a moment ago').count(), 0)
await mine.getByRole('button', { name: 'Save' }).click()
await mine.getByRole('heading', { name: 'Card payments' }).waitFor()
step('does not overwrite someone else silently')

// Approval, history, keyboard
await panel.getByLabel('Status').selectOption('Done')
await panel.getByText('It waits for Reviewer').waitFor()
assert.equal(await panel.getByLabel('Status').locator('option:checked').innerText(), 'In progress', 'the status shows what is, not what is wished')
await mine.locator('.waits.lit').getByRole('button', { name: 'Approve' }).click()
await column(ada, 'Done').locator('.task').waitFor()
await panel.getByRole('button', { name: 'History' }).click()
await panel.locator('.history').getByText('Owner approved').waitFor()
await panel.focus()
await ada.keyboard.press('Escape')
await panel.waitFor({ state: 'detached' })
step('is approved, and the task is done')

// No connection, and then it is back
await ada.context().setOffline(true)
await ada.getByText('No connection to Vatra').waitFor({ timeout: 15000 })
await api(access.token, 'POST', `/projects/${project}/tasks`, { title: 'While you were away' })
await ada.context().setOffline(false)
await column(ada, 'To do').getByText('While you were away').waitFor()
await ada.getByText('No connection to Vatra').waitFor({ state: 'detached' })
step('survives a lost connection')

// A telephone
const phone = await window_(access.token, { viewport: { width: 360, height: 700 }, hasTouch: true, isMobile: true, locale: 'uk-UA' })
await phone.getByRole('button', { name: 'Чекають на тебе' }).click()
await phone.getByText('Ніхто на тебе не чекає.').waitFor()
assert.equal(await phone.evaluate(() => document.documentElement.scrollWidth), 360)
step('fits a telephone and speaks Ukrainian')

assert.deepEqual(problems, [])
await browser.close()
console.log('The board works.')
