// Stop hook: when every "Done when" item for the current phase in PLAN.md is
// ticked, ask Claude to run the phase review. Otherwise, do nothing.
import { spawnSync } from 'node:child_process';
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

// Per conversation and reviewed commit, so a failing review can't loop forever
// and an unrelated conversation can't use up the attempts.
const MAX_ATTEMPTS = 4;

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const input = JSON.parse(readFileSync(0, 'utf8'));
// The hook itself has 60 seconds. Git must fail fast instead of prompting for
// credentials or waiting on an unreachable remote.
const run = (command, args) =>
  spawnSync(command, args, {
    cwd: root,
    encoding: 'utf8',
    timeout: 45_000,
    env: {
      ...process.env,
      GIT_TERMINAL_PROMPT: '0',
      GIT_SSH_COMMAND: process.env.GIT_SSH_COMMAND ?? 'ssh -o BatchMode=yes -o ConnectTimeout=10',
    },
  });
const git = (...args) => run('git', args).stdout?.trim() ?? '';
const allowStop = () => process.exit(0);
const say = (output) => {
  console.log(JSON.stringify(output));
  process.exit(0);
};

// Don't repeat a reminder Claude just answered, or interrupt running work.
if (input.stop_hook_active || input.background_tasks?.length) allowStop();

const phase = git('branch', '--show-current').match(/^phase(\d+)\//)?.[1];
if (!phase || !existsSync(join(root, 'PLAN.md'))) allowStop();

const plan = readFileSync(join(root, 'PLAN.md'), 'utf8');
const section = plan.split(/^## /m).find((part) => new RegExp(`^Phase ${phase}\\b`).test(part));
const doneWhen = section?.split(/^### /m).find((part) => part.startsWith('Done when'));
const items = doneWhen?.match(/^\s*- \[[ xX]\]/gm) ?? [];
if (!items.length || items.some((item) => item.includes('[ ]'))) allowStop();

const top = git('for-each-ref', '--sort=refname', '--format=%(refname:short)', `refs/heads/phase${phase}/`)
  .split('\n')
  .filter((branch) => branch && !branch.endsWith('-review-fixes'))
  .at(-1);
if (!top) allowStop();
const commit = git('rev-parse', top);
if (run('git', ['merge-base', '--is-ancestor', commit, 'origin/main']).status === 0) allowStop();

// The review writes "<complete|in-progress> <reviewed commit>" to this file.
const reviews = join(root, '.reviews');
const read = (name) => {
  const path = join(reviews, name);
  return existsSync(path) ? readFileSync(path, 'utf8').trim() : '';
};
const state = read(`phase-${phase}.state`);
if (state === `complete ${commit}`) allowStop();

// Every block counts as an attempt, including "can't start", so a stack
// problem nobody can fix doesn't block every turn forever.
const session = String(input.session_id ?? 'unknown').replace(/[^A-Za-z0-9-]/g, '');
const attemptsFile = `phase-${phase}.attempts-${session}`;
const [seen, count] = read(attemptsFile).split(' ');
const attempt = seen === commit ? Number(count) + 1 : 1;
mkdirSync(reviews, { recursive: true });
writeFileSync(join(reviews, attemptsFile), `${commit} ${attempt}`);
// Say once that it's giving up, then stay quiet for this commit.
if (attempt > MAX_ATTEMPTS + 1) allowStop();
if (attempt > MAX_ATTEMPTS) {
  say({
    systemMessage: `The Phase ${phase} review hasn't started or finished after ${MAX_ATTEMPTS} attempts. See .reviews/phase-${phase}.md, if it exists. To continue, ask Claude to run the phase-review skill for Phase ${phase}.`,
  });
}

const onlyIfBuilt = `If this conversation didn't build Phase ${phase}, don't do this; just stop.`;

// An interrupted review may have left its fix branch checked out or half done.
if (state !== `in-progress ${commit}`) {
  const stack = run(join(root, '.claude/skills/phase-review/scripts/stack.sh'), [phase]);
  const problem =
    stack.status !== 0
      ? stack.stderr || stack.stdout || String(stack.error)
      : stack.stdout.match(/^.*WARNING: (?:not pushed|differs from origin).*$/m)?.[0];
  if (problem) {
    say({
      decision: 'block',
      reason: `Every "Done when" item for Phase ${phase} is ticked, but its review can't start: ${problem.trim()}\n${onlyIfBuilt} Otherwise, fix it without force-pushing, merging, or discarding work. If you need Nour, explain why and stop.`,
    });
  }
}

say({
  decision: 'block',
  reason: `Every "Done when" item for Phase ${phase} is ticked, and its latest code hasn't been fully reviewed. ${onlyIfBuilt} Otherwise, use the Skill tool to run phase-review with only "${phase}" as its argument. It continues any unfinished review. Don't review the phase yourself or change files while it runs.`,
});
