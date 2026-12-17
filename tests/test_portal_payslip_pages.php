<?php
// Employee payslips page: year selector + totals; Home: year-to-date net card. Wiring checks.
$root = dirname(__DIR__);
$fail = 0;
function check($n, $ok) { echo ($ok ? 'PASS' : 'FAIL') . " - $n\n"; if (!$ok) { $GLOBALS['fail']++; } }
$read = fn($p) => is_file("$root/$p") ? file_get_contents("$root/$p") : '';
$pg = $read('portal/employee_payslips.php');
check('payslips page lists years and validates the requested one with pickYear', strpos($pg, 'payslipYears(') !== false && strpos($pg, 'pickYear(') !== false);
check('year comes from GET only through pickYear (never into SQL directly)', strpos($pg, "\$_GET['year']") !== false && !preg_match('/\\$_GET\[.year.\]\s*\)?\s*[.\'"]/', str_replace("pickYear(\$years, \$_GET['year']", '', $pg)));
check('year selector is a labelled GET form', strpos($pg, '<select') !== false && strpos($pg, 'for="pp-year"') !== false && strpos($pg, 'id="pp-year"') !== false && strpos($pg, 'method="get"') !== false);
check('totals strip shows gross, net and deductions', strpos($pg, 'yearTotals(') !== false && strpos($pg, 'pp-ytd') !== false && stripos($pg, 'Deductions') !== false && stripos($pg, 'Gross') !== false && stripos($pg, 'Net') !== false);
check('list is filtered to the chosen year', strpos($pg, 'payslips($tenantId, $employeeId, $year)') !== false);
check('payslip view by id reads a single whole number (a list is not record 1)', strpos($pg, '$svc->payslip($tenantId, $employeeId, \\App\\Support\\Input::int($_GET[\'id\'])') !== false);
check('values are escaped through $h/$m', substr_count($pg, '$m(') >= 4 && strpos($pg, '$h(') !== false);
$home = $read('portal/employee.php');
check('home shows a year-to-date net card for the current year', strpos($home, 'yearTotals(') !== false && strpos($home, "date('Y')") !== false && stripos($home, 'Year to date') !== false);
check('home links the card to this year on the payslips page', strpos($home, 'employee_payslips.php?year=') !== false);
exit($fail ? 1 : 0);
