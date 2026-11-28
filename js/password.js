/* Password strength guide. Advisory only: the server still accepts anything of 8 to 72 characters. */
(function (root) {
  // shortcut: a short common list, not a breach database; swap for a bigger list if this ever guards real accounts
  const COMMON = ['password', 'passw0rd', 'qwerty', 'qwerty123', 'qwertyuiop', 'letmein', 'welcome', 'admin', 'iloveyou', 'monkey',
    'dragon', 'football', 'baseball', 'abc123', '123456', '12345678', '123456789', '1234567890', '111111', '000000', 'qcu', 'qcu12345',
    'quezoncity', 'student', 'ifind', 'lostandfound', 'sunshine', 'princess', 'login', 'changeme'];
  const SEQUENCES = ['abcdefghijklmnopqrstuvwxyz', '0123456789', 'qwertyuiop', 'asdfghjkl', 'zxcvbnm'];

  const hasSequence = (s) => SEQUENCES.some((seq) => {
    for (let i = 0; i + 4 <= seq.length; i++) {
      const run = seq.slice(i, i + 4);
      if (s.includes(run) || s.includes([...run].reverse().join(''))) return true;
    }
    return false;
  });

  /** personal: strings from the user's own details (name, school ID, email name) the password should not contain. */
  function passwordStrength(pw, personal = []) {
    if (pw.length < 8) return { level: 0, label: 'Too short', tips: ['Use at least 8 characters.'] };
    const lower = pw.toLowerCase();
    const tips = [];
    const classes = [/[a-z]/, /[A-Z]/, /\d/, /[^A-Za-z0-9]/].filter((r) => r.test(pw)).length;
    let score = (pw.length >= 16 ? 3 : pw.length >= 12 ? 2 : 1) + (classes >= 3 ? 2 : classes === 2 ? 1 : 0);

    const letters = lower.replace(/[^a-z]/g, '');
    const common = COMMON.some((w) => lower === w || (w.length >= 6 && lower.includes(w)) || letters === w);
    const own = personal.map((p) => String(p ?? '').toLowerCase().replace(/[^a-z0-9]/g, '')).filter((p) => p.length >= 3)
      .some((p) => lower.replace(/[^a-z0-9]/g, '').includes(p));
    const patterned = /(.)\1{2,}/.test(pw) || hasSequence(lower);

    if (common) tips.push('This is a very common password. Pick something only you would think of.');
    if (own) tips.push('Avoid your name, email or school ID.');
    if (patterned) { score -= 1; tips.push('Avoid repeated or in-a-row characters like aaaa or 1234.'); }
    if (pw.length < 12) tips.push('Add more characters. 12 or more is much harder to guess.');
    if (classes < 3) tips.push('Mix upper and lower case letters, numbers and symbols.');

    let level = score >= 4 ? 3 : score >= 3 ? 2 : 1;
    if (common || own) level = 1; // a guessable password is weak however long it is
    return { level, label: ['Too short', 'Weak', 'Fair', 'Strong'][level], tips: tips.slice(0, 2) };
  }

  if (typeof module !== 'undefined') module.exports = { passwordStrength };
  else root.passwordStrength = passwordStrength;
})(typeof window !== 'undefined' ? window : globalThis);
