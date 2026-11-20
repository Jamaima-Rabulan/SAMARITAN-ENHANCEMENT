const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const path = require('node:path');
const filipino = JSON.parse(fs.readFileSync(path.join(__dirname, '../src/lib/translations.json')));
const source = fs.readFileSync(path.join(__dirname, '../src/lib/i18n.js'), 'utf8').replace(/^import .*;\n/, '').replace(/export /g, '');
function context(language) {
 const ctx = {filipino, localStorage: {getItem: () => language, setItem(){}}, document: {documentElement: {}}, window: {location: {reload(){}}}};
 vm.createContext(ctx); vm.runInContext(source + ';this.translate=t;', ctx); return ctx;
}
const fil=context('fil'), en=context('en');
assert.equal(fil.translate('Sign in'), 'Mag-sign in');
assert.equal(en.translate('Sign in'), 'Sign in');
assert.equal(fil.translate('Maria Santos'), 'Maria Santos');
assert.equal(fil.translate(1234), 1234);
assert.equal(fil.translate('Payments'), 'Mga bayad');
assert.equal(fil.document.documentElement.lang, 'fil');
assert.equal(en.document.documentElement.lang, 'en');
console.log('PASS: 7 language and record-preservation cases');
