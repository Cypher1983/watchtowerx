// The tone (a .tone--* class) each security grade shows in.
const GRADE_TONES = { A: 'success', B: 'success', C: 'warning', D: 'error', F: 'error' };

export const gradeTone = (grade) => GRADE_TONES[grade] ?? 'muted';
