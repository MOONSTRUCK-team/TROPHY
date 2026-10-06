// Local-only SMTP sink; never relays messages or connects to a provider.
const { SMTPServer } = require('smtp-server');
const fs = require('node:fs');
const path = require('node:path');
const dir = path.resolve('storage/app/private/mail-capture');
fs.mkdirSync(dir, { recursive: true });
const server = new SMTPServer({
  authOptional: true, disabledCommands: ['AUTH', 'STARTTLS'],
  onRcptTo(address, session, callback) {
    callback(address.address.toLowerCase().endsWith('.test') ? null : new Error('Only reserved .test recipients accepted'));
  },
  onData(stream, session, callback) {
    const name = `${Date.now()}-${require('node:crypto').randomUUID()}.eml`;
    const output = fs.createWriteStream(path.join(dir, name), { mode: 0o600 });
    stream.pipe(output); output.on('finish', () => { console.log(`Captured ${name}`); callback(); });
    output.on('error', callback);
  },
});
server.on('error', error => { console.error(error.message); process.exitCode = 1; });
server.listen(2525, '127.0.0.1', () => console.log('Local SMTP capture at 127.0.0.1:2525; messages in storage/app/private/mail-capture'));
process.on('SIGINT', () => server.close());
process.on('SIGTERM', () => server.close());
