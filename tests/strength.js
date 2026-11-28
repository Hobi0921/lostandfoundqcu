// Run with: node tests/strength.js (npm test runs it after the PHP suite)
const assert = require('node:assert/strict');
const { passwordStrength: s } = require('../js/password.js');

const level = (pw, personal) => s(pw, personal).level;
assert.equal(level('abc'), 0, 'under 8 characters is too short');
assert.equal(level('password1'), 1, 'common word is weak');
assert.equal(level('abcdefgh'), 1, 'all lowercase, a run, is weak');
assert.equal(level('aaaaaaaaaaaaaaaa'), 1, 'repeats are weak');
assert.equal(level('Maple7ridge'), 2, 'mixed 11-char is fair');
assert.equal(level('Violet-Kettle-93'), 3, 'long and mixed is strong');
assert.equal(level('Violet-Kettle-93', ['Violet']), 1, 'containing a personal detail is weak');
assert.equal(level('x25-9001xQ!zz', ['25-9001']), 1, 'containing the school ID is weak');
assert.ok(s('abc').tips.length >= 1 && s('password1').tips.length <= 2, 'tips are given, at most two');
console.log('strength: all passed');
