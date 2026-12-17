// Tests the form endpoint's checks. Run: composer test:js
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { errorSummary, escapeHtml, validate } from './forms.mjs';

const form = {
  id: 'report_a_pothole',
  fields: [
    { name: 'location', label: 'Street or place name', type: 'textfield', required: true, requiredError: 'Enter the street or place name', maxlength: 10, id: 'edit-location', errorBefore: 'edit-location' },
    { name: 'size', label: 'How big is the pothole?', type: 'radios', required: true, requiredError: 'Select how big the pothole is', options: ['small', 'large'], id: 'edit-size-small', errorBefore: 'edit-size' },
    { name: 'email', label: 'Email address (optional)', type: 'email', required: false, requiredError: '', maxlength: null, id: 'edit-email', errorBefore: 'edit-email' },
    { name: 'notes', label: 'Notes', type: 'textarea', required: true, requiredError: '', maxlength: null, id: 'edit-notes', errorBefore: 'edit-notes' },
  ],
};

function data(entries) {
  return new Map(Object.entries(entries));
}

const messages = (result) => result.errors.map((error) => error.message);

test('complete answers pass, trimmed', () => {
  const result = validate(form, data({ location: '  Mill Road ', size: 'small', email: '', notes: 'Deep' }));
  assert.deepEqual(result.errors, []);
  assert.deepEqual(result.values, { location: 'Mill Road', size: 'small', email: '', notes: 'Deep' });
});

test('missing answers use the form\'s message, or "Enter" and the label', () => {
  const result = validate(form, data({ location: ' ', email: '' }));
  assert.deepEqual(messages(result), [
    'Enter the street or place name',
    'Select how big the pothole is',
    'Enter notes',
  ]);
  assert.deepEqual(result.errors.map((error) => error.field.name), ['location', 'size', 'notes']);
});

test('an option that the form does not offer is an error', () => {
  const result = validate(form, data({ location: 'Mill Road', size: 'huge', notes: 'x' }));
  assert.deepEqual(messages(result), ['Select how big the pothole is']);
  assert.equal(result.values.size, 'huge');
});

test('answers longer than the field allows are errors, counted in characters', () => {
  assert.deepEqual(messages(validate(form, data({ location: 'Mill Roads!', size: 'small', notes: 'x' }))), [
    'Street or place name must be 10 characters or fewer',
  ]);
  assert.deepEqual(messages(validate(form, data({ location: 'Café Lane', size: 'small', notes: 'x' }))), []);
});

test('an email address must look like one; an empty optional one is fine', () => {
  assert.deepEqual(messages(validate(form, data({ location: 'A', size: 'small', notes: 'x', email: 'pat@' }))), [
    'Enter an email address in the correct format, like name@example.com',
  ]);
  assert.deepEqual(messages(validate(form, data({ location: 'A', size: 'small', notes: 'x', email: 'pat@example.com' }))), []);
});

test('answers to other names are ignored, and files count as no answer', () => {
  const result = validate(form, data({ location: new Blob(['x']), size: 'small', notes: 'x', form_build_id: 'abc', extra: 'y' }));
  assert.deepEqual(Object.keys(result.values), ['location', 'size', 'email', 'notes']);
  assert.deepEqual(messages(result), ['Enter the street or place name']);
});

test('the error summary links to each field and escapes the messages', () => {
  const html = errorSummary([{ field: { id: 'edit-location' }, message: 'Enter <b>"this"</b>' }]);
  assert.match(html, /<h2 class="error-summary__title" id="error-summary-title">There is a problem<\/h2>/);
  assert.match(html, /<li><a href="#edit-location">Enter &lt;b&gt;&quot;this&quot;&lt;\/b&gt;<\/a><\/li>/);
  assert.equal(escapeHtml(`<a href='x'>&`), '&lt;a href=&#39;x&#39;&gt;&amp;');
});
