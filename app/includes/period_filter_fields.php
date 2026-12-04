<?php
/**
 * Shared period controls: calendar-quarter shortcuts plus a year selector.
 * Expects $filter, $start, $end in scope. Optional: $year, $month, $periodOptions, $hideMonthOption.
 */
$filter        = is_string($filter ?? null) ? $filter : 'this_month';
$start         = $start ?? date('Y-m-01');
$end           = $end ?? date('Y-m-d');
$year          = $year ?? resolveFilterYear(queryValue('year'));
$month         = $month ?? queryValue('month');
$periodChoices = $periodOptions ?? periodOptions();
// Ensure Month option is available if not explicitly disabled
if (!isset($periodChoices['month']) && !in_array('month', $hideMonthOption ?? [], true)) {
    $periodChoices['month'] = 'Month';
}
$isCustom      = $filter === 'custom';
$isMonth       = $filter === 'month';
$showYear      = isQuarterFilter($filter) || $isMonth;
$showMonth     = $isMonth;
?>
<div class="col-6 col-md-3">
  <label class="form-label visually-hidden" for="periodFilter">Reporting period</label>
  <select name="filter" id="periodFilter" class="form-select form-select-sm period-filter-select" onchange="onPeriodFilterChange(this)" aria-label="Reporting period">
    <?php foreach ($periodChoices as $key => $label): ?>
      <option value="<?= e($key) ?>" <?= $filter === $key ? 'selected' : '' ?>><?= e($label) ?></option>
    <?php endforeach; ?>
  </select>
</div>
<div class="col-6 col-md-2 period-month-field <?= $showMonth ? '' : 'd-none' ?>">
  <label class="form-label visually-hidden" for="periodMonth">Month</label>
  <select name="month" id="periodMonth" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="Month" <?= $showMonth ? '' : 'disabled' ?>>
    <?php
    $months = [
        '01' => 'January', '02' => 'February', '03' => 'March', '04' => 'April',
        '05' => 'May', '06' => 'June', '07' => 'July', '08' => 'August',
        '09' => 'September', '10' => 'October', '11' => 'November', '12' => 'December'
    ];
    $mVal = is_scalar($month) ? (int) $month : 0;
    $selectedMonth = ($mVal >= 1 && $mVal <= 12) ? sprintf('%02d', $mVal) : date('m');
    foreach ($months as $mKey => $mLabel): ?>
      <option value="<?= e($mKey) ?>" <?= $selectedMonth === $mKey ? 'selected' : '' ?>><?= e($mLabel) ?></option>
    <?php endforeach; ?>
  </select>
</div>
<div class="col-6 col-md-2 period-year-field <?= $showYear ? '' : 'd-none' ?>">
  <label class="form-label visually-hidden" for="periodYear">Year</label>
  <select name="year" id="periodYear" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="Year" <?= $showYear ? '' : 'disabled' ?>>
    <?php
    $years = yearOptions();
    if (!in_array((int) $year, $years, true)) {
        $years[] = (int) $year;
        rsort($years);
    }
    foreach ($years as $y): ?>
      <option value="<?= (int) $y ?>" <?= (int) $year === (int) $y ? 'selected' : '' ?>><?= (int) $y ?></option>
    <?php endforeach; ?>
  </select>
</div>
<div class="col-6 col-md-2 period-date-field <?= $isCustom ? '' : 'd-none' ?>">
  <label class="form-label visually-hidden" for="periodDateFrom">From date</label>
  <input type="date" name="date_from" id="periodDateFrom" class="form-control form-control-sm" value="<?= e($start) ?>" aria-label="From date" <?= $isCustom ? '' : 'disabled' ?>>
</div>
<div class="col-6 col-md-2 period-date-field <?= $isCustom ? '' : 'd-none' ?>">
  <label class="form-label visually-hidden" for="periodDateTo">To date</label>
  <input type="date" name="date_to" id="periodDateTo" class="form-control form-control-sm" value="<?= e($end) ?>" aria-label="To date" <?= $isCustom ? '' : 'disabled' ?>>
</div>
<script>
function onPeriodFilterChange(select) {
  const form = select.closest('form');
  if (!form) return;
  const isCustom = select.value === 'custom';
  const isQuarter = /^q[1-4]$/.test(select.value) || select.value === 'this_quarter';
  const isMonth = select.value === 'month';
  form.querySelectorAll('.period-date-field').forEach(el => {
    el.classList.toggle('d-none', !isCustom);
    el.querySelectorAll('input').forEach(input => input.disabled = !isCustom);
  });
  form.querySelectorAll('.period-year-field').forEach(el => {
    el.classList.toggle('d-none', !(isQuarter || isMonth));
    el.querySelectorAll('select').forEach(s => s.disabled = !(isQuarter || isMonth));
  });
  form.querySelectorAll('.period-month-field').forEach(el => {
    el.classList.toggle('d-none', !isMonth);
    el.querySelectorAll('select').forEach(s => s.disabled = !isMonth);
  });
  if (!isCustom) {
    form.submit();
  }
}
</script>
