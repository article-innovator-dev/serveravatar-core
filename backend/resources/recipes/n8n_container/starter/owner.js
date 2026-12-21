// Creates n8n's owner account once, so that no visitor can claim a new n8n first.
// It runs beside n8n at every start and stops as soon as the account exists.
const account = { email: process.env.OWNER_EMAIL, firstName: 'Admin', lastName: 'Owner', password: process.env.OWNER_PASSWORD };
const sleep = (ms) => new Promise((done) => setTimeout(done, ms));

(async () => {
  for (let second = 0; second < 600; second++) {
    try {
      const answer = await fetch('http://127.0.0.1:5678/rest/owner/setup', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(account),
      });

      // The account exists already.
      if (answer.status === 400) return;

      // While n8n starts, it answers every request with 200 and a waiting page: only the account itself counts.
      const { data } = await answer.json();

      if (data?.email) {
        console.log('The n8n owner account was created.');
        return;
      }
    } catch {
      // n8n does not listen yet, or shows its waiting page.
    }

    await sleep(500);
  }

  console.error('The n8n owner account could not be created.');
})();
