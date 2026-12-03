<?php
// Employee portal: payslip years and year-to-date totals use only this employee's own posted payslips.
require __DIR__ . '/_harness.php';
use App\Services\EmployeePortalService as P;

[$c, $db] = nv_fresh_db();
$c->query("INSERT INTO tenants (id, tenant_code, name) VALUES (2, 'T2', 'Other Co')");
$c->query("INSERT INTO employee_list (id,tenant_id,employee_code,firstname,lastname,email,date_of_joining,salary,annual_salary,status,delete_flag) VALUES
 (1,1,'E1','Ana','Tui','ana@x.fj','2024-01-01',3000,36000,1,0),(2,1,'E2','Bob','Rabu','bob@x.fj','2024-01-01',2000,24000,1,0),(3,2,'E3','Cara','Other','cara@y.fj','2024-01-01',2000,24000,1,0)");
$ins = fn($id, $t, $e, $mon, $st, $g, $n, $date) => $c->query("INSERT INTO payroll_list (id,tenant_id,employee_id,salary_month,status,gross_salary,net_salary,pay_date) VALUES ($id,$t,$e,'$mon','$st',$g,$n," . ($date ? "'$date'" : 'NULL') . ")");
$ins(1, 1, 1, '2026-01', 'posted', 3000, 2500, '2026-01-28');
$ins(2, 1, 1, '2026-02', 'posted', 3000.50, 2500.25, '2026-02-27');
$ins(3, 1, 1, '2026-03', 'pending_approval', 9999, 9000, '2026-03-28');   // held: not visible
$ins(4, 1, 1, '2026-04', 'voided', 9999, 9000, '2026-04-28');             // voided: not visible
$ins(5, 1, 1, '2025-12', 'posted', 2800, 2300, '2025-12-29');             // another year
$ins(6, 1, 2, '2026-01', 'posted', 5000, 4000, '2026-01-28');             // a colleague
$ins(7, 2, 1, '2026-01', 'posted', 7000, 6000, '2026-01-28');             // same ids, other company
$c->query("INSERT INTO payroll_list (id,tenant_id,employee_id,salary_month,status,gross_salary,net_salary,pay_date,date_created) VALUES (8,1,1,'July 2024','posted',100,80,NULL,'2024-07-30 10:00:00')");  // no pay date: falls back to when it was created
$svc = new P($c);

check('years: only years with posted payslips, newest first', $svc->payslipYears(1, 1) === [2026, 2025, 2024]);
check("years: a colleague's and another company's years do not leak", $svc->payslipYears(1, 2) === [2026] && $svc->payslipYears(2, 1) === [2026] && $svc->payslipYears(1, 3) === []);

$t = $svc->yearTotals(1, 1, 2026);
check('totals: gross sums the two posted payslips', abs($t['gross'] - 6000.50) < 0.001);
check('totals: net sums the two posted payslips', abs($t['net'] - 5000.25) < 0.001);
check('totals: deductions are gross minus net', abs($t['deductions'] - 1000.25) < 0.001);
check('totals: count of payslips', $t['count'] === 2);
check('totals: held and voided payslips are excluded', $t['gross'] < 9000);
$t25 = $svc->yearTotals(1, 1, 2025);
check('totals: another year is separate', abs($t25['net'] - 2300) < 0.001 && $t25['count'] === 1);
check('totals: payslip with no pay date counts in the year it was created', $svc->yearTotals(1, 1, 2024)['count'] === 1);
$none = $svc->yearTotals(1, 1, 2019);
check('totals: a year with no payslips is zeros, not an error', $none === ['gross' => 0.0, 'net' => 0.0, 'deductions' => 0.0, 'count' => 0]);
check("totals: never include a colleague or another company", $svc->yearTotals(1, 2, 2026)['gross'] === 5000.0 && $svc->yearTotals(2, 1, 2026)['gross'] === 7000.0 && $svc->yearTotals(1, 3, 2026)['count'] === 0);

check('payslips(year) filters to that year', count($svc->payslips(1, 1, 2026)) === 2 && count($svc->payslips(1, 1, 2025)) === 1);
check('payslips without a year still lists every posted payslip', count($svc->payslips(1, 1)) === 4);
check('payslips(year) never shows held or voided ones', !in_array(3, array_column($svc->payslips(1, 1, 2026), 'id')) && !in_array(4, array_column($svc->payslips(1, 1, 2026), 'id')));

check('pickYear: a listed year is used', P::pickYear([2026, 2025], '2025') === 2025);
check('pickYear: junk, unlisted and empty fall back to the latest', P::pickYear([2026, 2025], 'abc') === 2026 && P::pickYear([2026, 2025], '1999') === 2026 && P::pickYear([2026, 2025], null) === 2026 && P::pickYear([2026, 2025], "2025' OR 1=1") === 2026);
check('pickYear: no years gives null', P::pickYear([], '2026') === null);
nv_done();
