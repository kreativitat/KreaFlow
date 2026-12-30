<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License,
 * or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    zsvacations.php
 * \ingroup dolizsynch
 * \brief   Annual vacation overview by employee.
 */

require '../../../main.inc.php';
require_once __DIR__ . '/../class/KreaFlowMonthlyVacationReport.class.php';

global $db, $conf, $langs, $user;

if (!function_exists('zsvacations_table_has_column')) {
	function zsvacations_table_has_column(DoliDB $db, $table, $column)
	{
		$sql = "SHOW COLUMNS FROM " . $table . " LIKE '" . $db->escape($column) . "'";
		$res = $db->query($sql);
		if (!$res) {
			return false;
		}
		$has = ($db->num_rows($res) > 0);
		$db->free($res);
		return $has;
	}
}

if (!function_exists('zsvacations_parse_id_list')) {
	function zsvacations_parse_id_list($raw)
	{
		$values = array();
		if (is_array($raw)) {
			$values = $raw;
		} else {
			$rawStr = trim((string) $raw);
			if ($rawStr === '') {
				return array();
			}
			$values = preg_split('/\s*,\s*/', $rawStr);
		}
		$ids = array();
		foreach ($values as $value) {
			$id = (int) $value;
			if ($id > 0) {
				$ids[$id] = $id;
			}
		}
		return array_values($ids);
	}
}

if (!function_exists('zsvacations_decode_overrides')) {
	function zsvacations_decode_overrides($raw)
	{
		$result = array(
			'forced_user_ids' => array(),
			'hidden_user_ids' => array(),
			'is_json' => false,
		);
		$rawStr = (string) $raw;
		if ($rawStr === '') {
			return $result;
		}
		$decoded = json_decode($rawStr, true);
		if (
			is_array($decoded) &&
			(array_key_exists('forced_user_ids', $decoded) || array_key_exists('hidden_user_ids', $decoded))
		) {
			$result['is_json'] = true;
			$forced = array();
			if (isset($decoded['forced_user_ids']) && is_array($decoded['forced_user_ids'])) {
				$forced = $decoded['forced_user_ids'];
			}
			$hidden = array();
			if (isset($decoded['hidden_user_ids']) && is_array($decoded['hidden_user_ids'])) {
				$hidden = $decoded['hidden_user_ids'];
			}
			$result['forced_user_ids'] = zsvacations_parse_id_list($forced);
			$result['hidden_user_ids'] = zsvacations_parse_id_list($hidden);
		}
		return $result;
	}
}

if (!function_exists('zsvacations_encode_overrides')) {
	function zsvacations_encode_overrides(array $forcedIds = array(), array $hiddenIds = array(), $forceJson = false)
	{
		$forcedIds = zsvacations_parse_id_list($forcedIds);
		$hiddenIds = zsvacations_parse_id_list($hiddenIds);
		if (!$forceJson && empty($forcedIds) && empty($hiddenIds)) {
			return '';
		}
		$payload = array(
			'forced_user_ids' => $forcedIds,
			'hidden_user_ids' => $hiddenIds,
		);
		$encoded = json_encode($payload, JSON_UNESCAPED_UNICODE);
		return $encoded === false ? '' : $encoded;
	}
}

$langs->loadLangs(['main', 'errors', 'dolizsynch@kreaflow', 'vacation_monthly@kreaflow']);

if (!KreaFlowVacationReport::canRead($conf, $user)) {
	accessforbidden();
}

$notesTable = MAIN_DB_PREFIX . "dolizsynch_year_notes";
$notesHasForced = zsvacations_table_has_column($db, $notesTable, 'forced_user_ids');
$notesHasHidden = zsvacations_table_has_column($db, $notesTable, 'hidden_user_ids');
$notesHasUpdatedBy = zsvacations_table_has_column($db, $notesTable, 'updated_by');

$action = GETPOST('action', 'alpha');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'get_year_overrides') {
	$year = (int) GETPOST('year', 'int');
	if ($year <= 0) {
		http_response_code(400);
		echo json_encode(['error' => 'Invalid year']);
		exit;
	}
	$sql = "SELECT note";
	if ($notesHasForced) {
		$sql .= ", forced_user_ids";
	}
	if ($notesHasHidden) {
		$sql .= ", hidden_user_ids";
	}
	$sql .= " FROM " . $notesTable;
	$sql .= " WHERE year = " . $year;
	$sql .= " AND entity IN (0, " . ((int) $conf->entity) . ")";
	$sql .= " ORDER BY entity DESC";
	$res = $db->query($sql);
	if (!$res) {
		http_response_code(500);
		echo json_encode(['error' => $db->lasterror()]);
		exit;
	}
	$forcedIds = array();
	$hiddenIds = array();
	if ($obj = $db->fetch_object($res)) {
		if ($notesHasForced) {
			$forcedIds = zsvacations_parse_id_list($obj->forced_user_ids ?? '');
		}
		if ($notesHasHidden) {
			$hiddenIds = zsvacations_parse_id_list($obj->hidden_user_ids ?? '');
		}
		if (!empty($obj->note)) {
			$decoded = zsvacations_decode_overrides($obj->note);
			if (!empty($decoded['is_json'])) {
				if (empty($forcedIds)) {
					$forcedIds = $decoded['forced_user_ids'];
				}
				if (empty($hiddenIds)) {
					$hiddenIds = $decoded['hidden_user_ids'];
				}
			}
		}
	}
	$db->free($res);
	echo json_encode(array('forced_user_ids' => $forcedIds, 'hidden_user_ids' => $hiddenIds));
	exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'save_year_overrides') {
	$year = (int) GETPOST('year', 'int');
	if ($year <= 0) {
		http_response_code(400);
		echo json_encode(['error' => 'Invalid year']);
		exit;
	}
	$forcedIds = zsvacations_parse_id_list(GETPOST('forced_user_ids', 'none'));
	$hiddenIds = zsvacations_parse_id_list(GETPOST('hidden_user_ids', 'none'));
	$notePayload = zsvacations_encode_overrides($forcedIds, $hiddenIds, true);

	$columns = array('entity', 'year', 'note');
	$values = array(
		(int) $conf->entity,
		$year,
		"'" . $db->escape($notePayload) . "'",
	);
	if ($notesHasForced) {
		$forcedCsv = implode(',', array_map('intval', $forcedIds));
		$columns[] = 'forced_user_ids';
		$values[] = $forcedCsv !== '' ? "'" . $db->escape($forcedCsv) . "'" : "NULL";
	}
	if ($notesHasHidden) {
		$hiddenCsv = implode(',', array_map('intval', $hiddenIds));
		$columns[] = 'hidden_user_ids';
		$values[] = $hiddenCsv !== '' ? "'" . $db->escape($hiddenCsv) . "'" : "NULL";
	}
	if ($notesHasUpdatedBy) {
		$columns[] = 'updated_by';
		$values[] = (int) $user->id;
	}
	$sqlSave = "REPLACE INTO " . $notesTable . " (" . implode(', ', $columns) . ")";
	$sqlSave .= " VALUES (" . implode(', ', $values) . ")";
	if (!$db->query($sqlSave)) {
		http_response_code(500);
		echo json_encode(['error' => $db->lasterror()]);
		exit;
	}
	echo json_encode(['success' => true]);
	exit;
}

$todayYear = (int) (new DateTimeImmutable('now', new DateTimeZone('Europe/Lisbon')))->format('Y');
$selectedYear = (int) GETPOST('year', 'int');
if ($selectedYear <= 0) {
	$selectedYear = $todayYear;
}

if ($selectedYear < 2000 || $selectedYear > 2100) {
	accessforbidden('Invalid year');
}
try {
	$report = KreaFlowMonthlyVacationReport::loadAnnual($db, $conf, $user, $selectedYear);
	[$sortColumn, $sortDirection] = KreaFlowMonthlyVacationReport::sortAnnualPeriods(
		$report,
		(string) GETPOST('sort_column', 'alphanohtml'),
		(string) GETPOST('sort_direction', 'alpha')
	);
} catch (RuntimeException $error) {
	dol_syslog('KreaFlow annual vacation report: ' . $error->getMessage(), LOG_ERR);
	http_response_code(500);
	setEventMessages($langs->trans('VacationMonthlyReadError'), null, 'errors');
	$report = null;
}
$years = $report['years'] ?? array($selectedYear);

$pageTitle = $langs->trans('VacationsYearTitle', $selectedYear);
llxHeader('', $pageTitle);
?>
<link rel="stylesheet" type="text/css" href="<?php echo dol_buildpath('/kreaflow/css/schedule_vacations.css', 1) . '?v=' . filemtime(__DIR__ . '/../css/schedule_vacations.css'); ?>">
<script src="<?php echo dol_buildpath('/kreaflow/js/schedule_vacations.js', 1) . '?v=' . filemtime(__DIR__ . '/../js/schedule_vacations.js'); ?>"></script>

<div class="vacations-container vacations-annual">
	<div class="vacations-header">
	<h2 class="vacations-title">
		<span class="vacations-title-text"><?php echo dol_escape_htmltag($pageTitle); ?></span>
		<button type="button" id="manage-employees-btn" class="vacations-title-btn"
			aria-label="<?php echo dol_escape_htmltag($langs->trans('ShiftPlannerManageEmployeesHint')); ?>"
			title="<?php echo dol_escape_htmltag($langs->trans('ShiftPlannerManageEmployeesHint')); ?>"></button>
	</h2>
		<div class="vacations-filters">
			<form method="get" id="vacations-filter-form">
				<input type="hidden" name="sort_column" value="<?php echo $sortColumn ?? 1; ?>">
				<input type="hidden" name="sort_direction" value="<?php echo $sortDirection ?? 'desc'; ?>">
				<label for="vacations-year"><?php echo $langs->trans('Year'); ?>:</label>
				<select class="flat" name="year" id="vacations-year">
					<?php foreach ($years as $year): ?>
						<option value="<?php echo (int) $year; ?>"
							<?php echo ($year == $selectedYear) ? 'selected' : ''; ?>>
							<?php echo (int) $year; ?>
						</option>
					<?php endforeach; ?>
				</select>
				<button class="button" type="submit"><?php echo dol_escape_htmltag($langs->trans('Refresh')); ?></button>
			</form>
			<button type="submit" class="button vacations-print-btn" form="vacations-filter-form"
				formaction="<?php echo dol_escape_htmltag(dol_buildpath('/kreaflow/leaves/zsvacations_print.php', 1)); ?>" formtarget="_blank">
				<?php echo dol_escape_htmltag($langs->trans('VacationPrintPdf')); ?>
			</button>
		</div>
	</div>

	<p class="vacations-company opacitymedium"><?php echo dol_escape_htmltag($mysoc->name); ?></p>
	<?php if (!empty($report['invalid_records'])): ?>
		<div class="warning"><?php echo dol_escape_htmltag($langs->trans('VacationMonthlyInvalid', $report['invalid_records'])); ?></div>
	<?php endif; ?>
	<?php if (!empty($report['employees'])): ?>
		<table class="vacations-table">
			<thead class="liste_titre sticky">
				<tr>
					<?php
					$columns = ['Ref', 'DateStart', 'EndDate', 'VacationMonthlyWeekdays', 'VacationMonthlyCalendarDays'];
					foreach ($columns as $index => $label):
						$active = $sortColumn === $index;
						$next = $active && $sortDirection === 'asc' ? 'desc' : 'asc';
						$href = '?year=' . $selectedYear . '&sort_column=' . $index . '&sort_direction=' . $next;
						?>
						<th scope="col"<?php if ($active) echo ' aria-sort="' . ($sortDirection === 'asc' ? 'ascending' : 'descending') . '"'; ?>>
							<a href="<?php echo dol_escape_htmltag($href); ?>">
								<?php echo dol_escape_htmltag($langs->trans($label)); ?>
								<span aria-hidden="true"><?php echo $active ? ($sortDirection === 'asc' ? '▲' : '▼') : '↕'; ?></span>
							</a>
						</th>
					<?php endforeach; ?>
				</tr>
			</thead>
			<?php foreach ($report['employees'] as $empId => $employee): ?>
				<?php
				$name = $employee['name'];
				$records = $employee['periods'];
				$totalWorkdays = $employee['weekdays'];
				$totalCalendarDays = $employee['scheduled'];
				?>
				<tbody class="vacations-employee" data-emp-id="<?php echo (int) $empId; ?>" data-emp-name="<?php echo dol_escape_htmltag($name); ?>">
					<tr><th scope="rowgroup" colspan="5"><h3>
						<?php
						$empLink = dol_buildpath('/user/card.php', 1) . '?id=' . (int) $empId;
						echo '<a href="' . dol_escape_htmltag($empLink) . '" target="_blank" rel="noopener noreferrer">' . dol_escape_htmltag($name) . '</a>';
						?>
                        <small class="vacations-employee-total"><?php echo KreaFlowVacationReport::number($totalCalendarDays); ?> <?php echo $langs->trans('VacationMonthlyCalendarDays'); ?> (<?php echo KreaFlowVacationReport::number($totalWorkdays); ?> <?php echo $langs->trans('VacationMonthlyWeekdays'); ?>)</small>
					</h3></th></tr>
					<?php foreach ($records as $record): ?>
						<?php
						$sortValues = [$record['id'], $record['start'], $record['end'], $record['weekdays'], $record['calendar_days']];
						?>
						<tr data-period-sort="<?php echo dol_escape_htmltag(json_encode($sortValues)); ?>">
							<td>
								<?php
								$refLabel = 'LV' . (int) $record['id'];
								$refLink = dol_buildpath('/kreaflow/leaves/card.php', 1) . '?id=' . (int) $record['id'];
								echo '<a href="' . dol_escape_htmltag($refLink) . '" target="_blank" rel="noopener noreferrer">' . dol_escape_htmltag($refLabel) . '</a>';
								?>
							</td>
							<td data-label="<?php echo dol_escape_htmltag($langs->trans('DateStart')); ?>"><?php echo (new DateTimeImmutable($record['start']))->format('d/m/Y'); ?></td>
							<td data-label="<?php echo dol_escape_htmltag($langs->trans('EndDate')); ?>"><?php echo (new DateTimeImmutable($record['end']))->format('d/m/Y'); ?></td>
							<td data-label="<?php echo dol_escape_htmltag($langs->trans('VacationMonthlyWeekdays')); ?>"><?php echo KreaFlowVacationReport::number($record['weekdays']); ?></td>
							<td data-label="<?php echo dol_escape_htmltag($langs->trans('VacationMonthlyCalendarDays')); ?>"><?php echo KreaFlowVacationReport::number($record['calendar_days']); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			<?php endforeach; ?>
		</table>
	<?php elseif ($report): ?>
		<div class="no-records">
			<?php echo $langs->trans('NoDataFound'); ?>
		</div>
	<?php endif; ?>
</div>

<div id="employee-manager-modal" class="employee-manager-modal" aria-hidden="true">
	<div class="employee-manager-backdrop" data-employee-manager-close></div>
	<div class="employee-manager-dialog" role="dialog" aria-modal="true" aria-labelledby="employee-manager-title">
		<div class="employee-manager-header">
			<h3 id="employee-manager-title"><?php echo $langs->transnoentities('ShiftPlannerManageEmployeesTitle'); ?></h3>
			<button type="button" class="employee-manager-close" data-employee-manager-close aria-label="<?php echo dol_escape_htmltag($langs->transnoentities('Close')); ?>">&times;</button>
		</div>
		<p class="employee-manager-hint"><?php echo $langs->transnoentities('ShiftPlannerManageEmployeesHint'); ?></p>
		<div class="employee-manager-search">
			<input type="text" id="employee-manager-search" placeholder="<?php echo dol_escape_htmltag($langs->transnoentities('ShiftPlannerManageEmployeesSearch')); ?>">
		</div>
		<div id="employee-manager-feedback" class="employee-manager-feedback" role="alert" style="display:none;"></div>
		<div id="employee-manager-list" class="employee-manager-list" role="listbox" aria-live="polite"></div>
		<div id="employee-manager-empty" class="employee-manager-empty" style="display:none;">
			<?php echo $langs->transnoentities('ShiftPlannerManageEmployeesEmpty'); ?>
		</div>
		<div class="employee-manager-footer">
			<button type="button" id="employee-manager-cancel" class="button"><?php echo $langs->transnoentities('ShiftPlannerManageEmployeesCancel'); ?></button>
			<button type="button" id="employee-manager-save" class="button"><?php echo $langs->transnoentities('ShiftPlannerManageEmployeesSave'); ?></button>
		</div>
	</div>
</div>

<script>
	(function () {
		const selectedYear = <?php echo (int) $selectedYear; ?>;
		const manageBtn = document.getElementById("manage-employees-btn");
		const titleEl = document.querySelector(".vacations-title");
		const modal = document.getElementById("employee-manager-modal");
		const listEl = document.getElementById("employee-manager-list");
		const emptyEl = document.getElementById("employee-manager-empty");
		const searchInput = document.getElementById("employee-manager-search");
		const saveBtn = document.getElementById("employee-manager-save");
		const cancelBtn = document.getElementById("employee-manager-cancel");
		const backdropTriggers = document.querySelectorAll("[data-employee-manager-close]");
		if ((!manageBtn && !titleEl) || !modal || !listEl) return;

		let employees = [];
		let overridesLoaded = false;
		let storedForced = new Set();
		let storedHidden = new Set();
		let draftHidden = new Set();

		function normalizeSearchText(value) {
			if (!value) return "";
			return value
				.toString()
				.normalize("NFD")
				.replace(/[\u0300-\u036f]/g, "")
				.toLowerCase();
		}

		function escapeHtml(value) {
			return String(value || "")
				.replace(/&/g, "&amp;")
				.replace(/</g, "&lt;")
				.replace(/>/g, "&gt;")
				.replace(/"/g, "&quot;")
				.replace(/'/g, "&#39;");
		}

		function collectEmployees() {
			employees = [];
			document.querySelectorAll(".vacations-employee[data-emp-id]").forEach((row) => {
				const id = row.dataset.empId || "";
				if (!id) return;
				const name = row.dataset.empName || "";
				employees.push({
					id: String(id),
					name: name,
					row: row,
				});
			});
		}

		function applyVisibility(hiddenSet) {
			employees.forEach((emp) => {
				const isHidden = hiddenSet && hiddenSet.has(emp.id);
				emp.row.classList.toggle("vacations-employee-hidden", isHidden);
				emp.row.dataset.hidden = isHidden ? "1" : "0";
			});
		}

		async function fetchYearOverrides() {
			const payload = new URLSearchParams({
				action: "get_year_overrides",
				year: selectedYear,
			});
			const resp = await fetch(window.location.href, {
				method: "POST",
				headers: { "Content-Type": "application/x-www-form-urlencoded" },
				body: payload,
			});
			if (!resp.ok) {
				throw new Error(`HTTP ${resp.status}`);
			}
			const data = await resp.json();
			return {
				forced: Array.isArray(data.forced_user_ids) ? data.forced_user_ids : [],
				hidden: Array.isArray(data.hidden_user_ids) ? data.hidden_user_ids : [],
			};
		}

		async function saveYearOverrides(forcedSet, hiddenSet) {
			const payload = new URLSearchParams({
				action: "save_year_overrides",
				year: selectedYear,
				forced_user_ids: Array.from(forcedSet).join(","),
				hidden_user_ids: Array.from(hiddenSet).join(","),
			});
			const resp = await fetch(window.location.href, {
				method: "POST",
				headers: { "Content-Type": "application/x-www-form-urlencoded" },
				body: payload,
			});
			let data = null;
			try {
				data = await resp.json();
			} catch (err) {
				data = null;
			}
			if (!resp.ok || !data || !data.success) {
				throw new Error((data && data.error) ? data.error : `HTTP ${resp.status}`);
			}
			return true;
		}

		async function loadOverrides(force = false) {
			if (overridesLoaded && !force) return;
			const data = await fetchYearOverrides();
			storedForced = new Set((data.forced || []).map((id) => String(id)));
			storedHidden = new Set((data.hidden || []).map((id) => String(id)));
			overridesLoaded = true;
		}

		function renderList() {
			const term = normalizeSearchText(searchInput && searchInput.value ? searchInput.value.trim() : "");
			const filtered = employees.filter((emp) => {
				if (!term) return true;
				const haystack = normalizeSearchText(`${emp.name} ${emp.id}`);
				return haystack.includes(term);
			});
			if (emptyEl) {
				emptyEl.style.display = filtered.length ? "none" : "block";
			}
			if (!filtered.length) {
				listEl.innerHTML = "";
				return;
			}
			listEl.innerHTML = filtered
				.map((emp) => {
					const checked = draftHidden.has(emp.id) ? "" : "checked";
					return `<label class="employee-manager-item">
						<input type="checkbox" data-user-id="${emp.id}" ${checked}>
						<div class="employee-manager-info">
							<span class="employee-manager-name">${escapeHtml(emp.name || emp.id)}</span>
						</div>
					</label>`;
				})
				.join("");
		}

		async function openModal() {
			collectEmployees();
			try {
				await loadOverrides();
			} catch (err) {
				overridesLoaded = false;
				storedForced = new Set();
				storedHidden = new Set();
			}
			draftHidden = new Set(storedHidden);
			if (searchInput) {
				searchInput.value = "";
			}
			renderList();
			modal.classList.add("open");
			modal.setAttribute("aria-hidden", "false");
		}

		function closeModal() {
			modal.classList.remove("open");
			modal.setAttribute("aria-hidden", "true");
		}

		if (manageBtn) {
			manageBtn.addEventListener("click", openModal);
		}
		if (titleEl) {
			titleEl.addEventListener("click", openModal);
		}
		if (searchInput) {
			searchInput.addEventListener("input", () => {
				renderList();
			});
		}
		if (listEl) {
			listEl.addEventListener("change", (e) => {
				const target = e.target;
				if (!target || !target.matches('input[type="checkbox"][data-user-id]')) return;
				const userId = target.dataset.userId;
				if (!userId) return;
				if (target.checked) {
					draftHidden.delete(String(userId));
				} else {
					draftHidden.add(String(userId));
				}
			});
		}
		if (saveBtn) {
			saveBtn.addEventListener("click", async () => {
				saveBtn.disabled = true;
				try {
					await saveYearOverrides(storedForced, draftHidden);
					storedHidden = new Set(draftHidden);
					applyVisibility(storedHidden);
					closeModal();
				} catch (err) {
					saveBtn.disabled = false;
					closeModal();
				}
			});
		}
		if (cancelBtn) {
			cancelBtn.addEventListener("click", closeModal);
		}
		if (backdropTriggers && backdropTriggers.length) {
			backdropTriggers.forEach((trigger) => {
				trigger.addEventListener("click", closeModal);
			});
		}

		collectEmployees();
		loadOverrides()
			.then(() => {
				if (storedHidden.size) {
					applyVisibility(storedHidden);
				}
			})
			.catch(() => {});
	})();
</script>

<?php
llxFooter();
$db->close();
