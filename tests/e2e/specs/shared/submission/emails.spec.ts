import { createContactForm, emptyMailbox, fillContactForm, mailbox, submitForm, test, expect } from '../../../utils/forms';
import { wpEval } from '../../../utils/wp-env';

test('a submission emails the site owner and the visitor', async ({ visitor }) => {
  const { pageUrl } = createContactForm('Emails', {
    settings: {
      email: {
        connection_1: { evf_email_subject: 'Emails: new entry' },
        connection_2: {
          enable_email_notification: '1',
          connection_name: 'Visitor',
          evf_to_email: '{field_id="email"}',
          evf_email_subject: 'Emails: thank you',
          evf_email_message: 'We got your message about {field_id="subject"}.',
        },
      },
    },
  });
  emptyMailbox();
  await visitor.goto(pageUrl);
  await fillContactForm(visitor, {
    fullname: 'Asha Rai',
    email: 'asha.emails@example.com',
    subject: 'Opening hours',
    message: 'Are you open on Sunday?',
  });
  await submitForm(visitor);

  const sent = mailbox();
  expect(sent.map(({ to, subject }) => [String(to), subject])).toEqual([
    [wpEval<string>("get_option( 'admin_email' )"), 'Emails: new entry'],
    ['asha.emails@example.com', 'Emails: thank you'],
  ]);
  for (const answer of ['Asha Rai', 'asha.emails@example.com', 'Opening hours', 'Are you open on Sunday?']) {
    expect(sent[0].message, 'The owner email is missing an answer.').toContain(answer);
  }
  expect(sent[1].message).toContain('We got your message about Opening hours.');
});
