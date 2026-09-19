const expectedProjectName = process.env.BASE44_EXPECTED_PROJECT_NAME || 'SolutionsIMPACT Onboard';
const currentProjectName = process.env.BASE44_CURRENT_PROJECT_NAME || '';
const currentProjectUrl = process.env.BASE44_CURRENT_PROJECT_URL || '';
const allowedProjectUrlPattern = process.env.BASE44_ALLOWED_PROJECT_URL_PATTERN || '';

const failures = [];

if (!currentProjectName.trim()) {
  failures.push('BASE44_CURRENT_PROJECT_NAME');
} else if (normalize(currentProjectName) !== normalize(expectedProjectName)) {
  failures.push('BASE44_CURRENT_PROJECT_NAME_MISMATCH');
}

if (!currentProjectUrl.trim()) {
  failures.push('BASE44_CURRENT_PROJECT_URL');
}

if (allowedProjectUrlPattern) {
  const matcher = new RegExp(allowedProjectUrlPattern);
  if (!matcher.test(currentProjectUrl)) {
    failures.push('BASE44_CURRENT_PROJECT_URL_MISMATCH');
  }
}

const ok = failures.length === 0;

console.log(JSON.stringify({
  ok,
  expected_project_name: expectedProjectName,
  current_project_name: currentProjectName ? '[provided]' : '',
  current_project_url: currentProjectUrl ? '[provided]' : '',
  allowed_project_url_pattern: allowedProjectUrlPattern ? '[provided]' : '',
  failures,
  redacted: true
}));

process.exit(ok ? 0 : 1);

function normalize(value) {
  return String(value).trim().replace(/\s+/g, ' ').toLowerCase();
}
