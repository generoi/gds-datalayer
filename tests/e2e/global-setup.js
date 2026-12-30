const {execFileSync} = require('child_process');
const fs = require('fs');
const path = require('path');

// Sets the test site up for the shop in SHOP (blocks or classic) and leaves
// its addresses where the specs read them (helpers.js).
module.exports = async () => {
  const output = execFileSync(
    'pnpm',
    [
      'exec',
      'wp-env',
      'run',
      'tests-cli',
      '--env-cwd=wp-content/plugins/gds-datalayer',
      'bash',
      'tests/e2e/seed.sh',
      process.env.SHOP || 'blocks',
    ],
    {encoding: 'utf-8', cwd: path.join(__dirname, '../..')},
  );
  const site = output.match(/^SITE=(.*)$/m);
  if (!site) {
    throw new Error(`The seed failed:\n${output}`);
  }
  fs.mkdirSync(path.join(__dirname, 'artifacts'), {recursive: true});
  fs.writeFileSync(path.join(__dirname, 'artifacts', 'site.json'), site[1]);
};
