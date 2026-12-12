// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * JavaScript module for tool_bulkcohortsync.
 *
 * @module     tool_bulkcohortsync/main
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Initialize the bulk cohort sync interface.
 *
 * @param {String} selectedStr Translated string for 'selected'.
 */
export const init = (selectedStr) => {
    const labelSelected = selectedStr || 'Selected';

    const coursesCounter = document.getElementById('courses-counter');
    const cohortsCounter = document.getElementById('cohorts-counter');
    const courseCheckboxes = document.querySelectorAll('.course-checkbox');
    const cohortCheckboxes = document.querySelectorAll('.cohort-checkbox');

    /**
     * Update the selected courses counter badge.
     */
    const updateCoursesCounter = () => {
        if (coursesCounter) {
            const checkedCount = document.querySelectorAll('.course-checkbox:checked').length;
            coursesCounter.textContent = `${checkedCount} ${labelSelected}`;
        }
    };

    /**
     * Update the selected cohorts counter badge.
     */
    const updateCohortsCounter = () => {
        if (cohortsCounter) {
            const checkedCount = document.querySelectorAll('.cohort-checkbox:checked').length;
            cohortsCounter.textContent = `${checkedCount} ${labelSelected}`;
        }
    };

    // Category collapse/expand (manual click only).
    document.querySelectorAll('.cat-header').forEach((header) => {
        header.addEventListener('click', (e) => {
            if (e.target.classList.contains('cat-select-link')) {
                return;
            }
            const catid = header.getAttribute('data-catid');
            const body = document.getElementById(`cat-body-${catid}`);
            if (body) {
                if (body.classList.contains('hidden')) {
                    body.classList.remove('hidden');
                    header.classList.remove('collapsed');
                } else {
                    body.classList.add('hidden');
                    header.classList.add('collapsed');
                }
            }
        });
    });

    // Per-category select/deselect links.
    document.querySelectorAll('.cat-select-link').forEach((link) => {
        link.addEventListener('click', (e) => {
            e.stopPropagation();
            const catid = link.getAttribute('data-catid');
            const action = link.getAttribute('data-action');
            const container = document.getElementById(`cat-body-${catid}`);
            if (container) {
                container.querySelectorAll('.course-checkbox').forEach((cb) => {
                    cb.checked = (action === 'select');
                });
            }
            updateCoursesCounter();
        });
    });

    // Search filter for courses (preserves collapsed state).
    const courseSearch = document.getElementById('course-search');
    if (courseSearch) {
        courseSearch.addEventListener('input', () => {
            const query = courseSearch.value.toLowerCase().trim();
            document.querySelectorAll('.cat-group').forEach((group) => {
                const items = group.querySelectorAll('.course-item');
                let anyVisible = false;
                items.forEach((item) => {
                    const name = item.getAttribute('data-name') || '';
                    const show = name.indexOf(query) !== -1;
                    item.style.display = show ? 'flex' : 'none';
                    if (show) {
                        anyVisible = true;
                    }
                });
                group.style.display = (query === '' || anyVisible) ? '' : 'none';
            });
        });
    }

    // Search filter for cohorts.
    const cohortSearch = document.getElementById('cohort-search');
    if (cohortSearch) {
        cohortSearch.addEventListener('input', () => {
            const query = cohortSearch.value.toLowerCase().trim();
            document.querySelectorAll('.cohort-item').forEach((item) => {
                const name = item.getAttribute('data-name') || '';
                item.style.display = (name.indexOf(query) !== -1) ? 'flex' : 'none';
            });
        });
    }

    // Counter change listeners.
    courseCheckboxes.forEach((cb) => {
        cb.addEventListener('change', updateCoursesCounter);
    });
    cohortCheckboxes.forEach((cb) => {
        cb.addEventListener('change', updateCohortsCounter);
    });

    // Global Select All / Deselect All actions.
    const selAllCourses = document.getElementById('select-all-courses');
    if (selAllCourses) {
        selAllCourses.addEventListener('click', (e) => {
            e.preventDefault();
            courseCheckboxes.forEach((cb) => {
                const parentItem = cb.closest('.course-item');
                if (!parentItem || parentItem.style.display !== 'none') {
                    cb.checked = true;
                }
            });
            updateCoursesCounter();
        });
    }

    const deselAllCourses = document.getElementById('deselect-all-courses');
    if (deselAllCourses) {
        deselAllCourses.addEventListener('click', (e) => {
            e.preventDefault();
            courseCheckboxes.forEach((cb) => {
                cb.checked = false;
            });
            updateCoursesCounter();
        });
    }

    const selAllCohorts = document.getElementById('select-all-cohorts');
    if (selAllCohorts) {
        selAllCohorts.addEventListener('click', (e) => {
            e.preventDefault();
            cohortCheckboxes.forEach((cb) => {
                const parentItem = cb.closest('.cohort-item');
                if (!parentItem || parentItem.style.display !== 'none') {
                    cb.checked = true;
                }
            });
            updateCohortsCounter();
        });
    }

    const deselAllCohorts = document.getElementById('deselect-all-cohorts');
    if (deselAllCohorts) {
        deselAllCohorts.addEventListener('click', (e) => {
            e.preventDefault();
            cohortCheckboxes.forEach((cb) => {
                cb.checked = false;
            });
            updateCohortsCounter();
        });
    }
};

/**
 * Initialize the bulk resources upload category selector.
 */
export const initResources = () => {
    const categorySelect = document.querySelector('[data-action="autosubmit-category"]');
    if (categorySelect && categorySelect.form) {
        categorySelect.addEventListener('change', () => {
            categorySelect.form.submit();
        });
    }
};
