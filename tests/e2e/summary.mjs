// Turns Playwright's results.json into the short text for the PR comment and the run's page (see e2e.yml).
import { appendFileSync, readFileSync } from 'node:fs';

let report;
try {
  report = JSON.parse(readFileSync(process.argv[2], 'utf8'));
} catch {
  process.exit(0); // The run stopped before the tests. The comment says so.
}

const found = { unexpected: [], flaky: [], notRun: 0, skipped: 0, expected: 0 };
const walk = (suite) => {
  for (const spec of suite.specs ?? []) {
    for (const test of spec.tests) {
      if (test.status === 'skipped') {
        // Never started, for example because the setup it needs failed.
        found[test.results.length ? 'skipped' : 'notRun']++;
      } else if (test.status === 'expected') {
        found.expected++;
      } else {
        found[test.status].push(name(spec));
      }
    }
  }
  (suite.suites ?? []).forEach(walk);
};
// The tags in a title (@security, @forms) and any other @name must not notify GitHub users, so names go in code marks.
const name = ({ file, title }) =>
  '- `' + `${file.split('/').pop().replace(/\.\w+\.ts$/, '')}: ${title.replace(/ @[\w-]+/g, '')}`.replace(/[`\s]+/g, ' ') + '`';
report.suites.forEach(walk);

const counts = [
  [found.unexpected.length, 'failed'],
  [found.expected, 'passed'],
  [found.flaky.length, 'passed on a retry'],
  [found.skipped, 'skipped'],
  [found.notRun, 'did not run'],
]
  .filter(([number]) => number)
  .map(([number, label]) => `${number} ${label}`)
  .join(', ');

const list = (title, names) =>
  names.length ? `\n**${title}**\n${names.slice(0, 20).join('\n')}\n${names.length > 20 ? `- and ${names.length - 20} more\n` : ''}` : '';
const text = `${counts}. The tests took ${Math.ceil(report.stats.duration / 60000)} min.\n${list('Failed', found.unexpected)}${list('Passed only on a retry', found.flaky)}`;

console.log(text);
if (process.env.GITHUB_OUTPUT) {
  appendFileSync(process.env.GITHUB_STEP_SUMMARY, `\n${text}\n`);
  appendFileSync(process.env.GITHUB_OUTPUT, `text<<E2E_SUMMARY\n${text}\nE2E_SUMMARY\n`);
}
