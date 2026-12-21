// Creates Uptime Kuma's administrator once, so that no visitor can claim a new installation first.
// It runs beside Uptime Kuma at every start and stops as soon as the account exists.
const { io } = require('/app/node_modules/socket.io-client');

const socket = io('ws://127.0.0.1:3001', { transports: ['websocket'], reconnectionDelay: 500, reconnectionDelayMax: 1000 });
const stop = (code, message) => {
  if (message) console.log(message);
  socket.close();
  process.exit(code);
};

// Asked again until it answers: a question that arrives while Uptime Kuma is still starting gets no answer.
const ask = () => {
  socket.timeout(1500).emit('needSetup', (silent, needed) => {
    if (silent) return ask();
    if (!needed) return stop(0);

    socket.timeout(15000).emit('setup', 'admin', process.env.ADMIN_PASSWORD, (lost, result) => {
      if (lost) return ask();
      stop(result.ok ? 0 : 1, result.ok ? 'The Uptime Kuma administrator was created.' : `The Uptime Kuma administrator was not created: ${result.msg}`);
    });
  });
};

setTimeout(() => stop(1, 'The Uptime Kuma administrator could not be created.'), 600000);
socket.once('connect', ask);
