/**
 * assets/js/main.js
 * Asynchronous Fetch API & DOM Interactions
 * Forma Wellbeing - COM6011 Web Application Development
 */

document.addEventListener('DOMContentLoaded', function () {

    // Select all status toggle buttons in my_regime.php
    const toggleButtons = document.querySelectorAll('.toggle-status-btn');

    toggleButtons.forEach(button => {
        button.addEventListener('click', async function () {
            const activityId = this.getAttribute('data-activity-id');
            const currentStatus = this.getAttribute('data-current-status');
            const newStatus = (currentStatus === 'Completed') ? 'Pending' : 'Completed';

            // Disable button during network request
            this.disabled = true;
            this.textContent = 'Updating...';

            try {
                // Send asynchronous fetch request to API handler
                const response = await fetch('api_update_activity.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        activity_id: activityId,
                        status: newStatus
                    })
                });

                const data = await response.json();

                if (response.ok && data.success) {
                    // 1. Update Button State (compact calendar labels)
                    this.setAttribute('data-current-status', newStatus);
                    if (newStatus === 'Completed') {
                        this.textContent = '✓ Done';
                        this.classList.remove('btn-primary');
                        this.classList.add('btn-secondary');
                    } else {
                        this.textContent = 'Complete';
                        this.classList.remove('btn-secondary');
                        this.classList.add('btn-primary');
                    }

                    // 2. Reflect completion on the calendar event card
                    const eventCard = this.closest('.cal-event');
                    if (eventCard) {
                        eventCard.classList.toggle('is-completed', newStatus === 'Completed');
                        const statusText = eventCard.querySelector('.cal-event-status');
                        if (statusText) statusText.textContent = newStatus;
                    }

                    // 3. Update Status Badge Pill DOM Element (legacy list view, if present)
                    const statusPill = document.getElementById(`status-pill-${activityId}`);
                    if (statusPill) {
                        statusPill.textContent = newStatus;
                        if (newStatus === 'Completed') {
                            statusPill.classList.remove('pt');
                            statusPill.classList.add('client');
                        } else {
                            statusPill.classList.remove('client');
                            statusPill.classList.add('pt');
                        }
                    }

                    // 4. Update Progress Counters DOM Elements
                    if (data.stats) {
                        const compElem = document.getElementById('stat-completed');
                        const pendElem = document.getElementById('stat-pending');
                        const totElem  = document.getElementById('stat-total');

                        if (compElem) compElem.textContent = data.stats.completed;
                        if (pendElem) pendElem.textContent = data.stats.pending;
                        if (totElem)  totElem.textContent  = data.stats.total;
                    }

                } else {
                    alert(data.message || 'Error updating status.');
                    this.textContent = (currentStatus === 'Completed') ? '✓ Done' : 'Complete';
                }

            } catch (error) {
                console.error('Fetch Error:', error);
                alert('Connection error. Please try again.');
                this.textContent = (currentStatus === 'Completed') ? '✓ Done' : 'Complete';
            } finally {
                this.disabled = false;
            }
        });
    });

    // ========================================================================
    // EXERCISE DETAIL MODAL (exercises.php)
    // ========================================================================
    const modal = document.getElementById('exerciseModal');

    if (modal) {
        const diffClassMap = {
            'Beginner': 'diff-beginner',
            'Intermediate': 'diff-intermediate',
            'Advanced': 'diff-advanced'
        };

        const openModal = (data) => {
            document.getElementById('modalTitle').textContent = data.name || '';
            document.getElementById('modalMuscle').textContent = data.muscle_group || '';
            document.getElementById('modalEquipment').textContent = data.equipment || 'None';
            document.getElementById('modalDescription').textContent = data.description || '';

            const diffEl = document.getElementById('modalDiff');
            diffEl.textContent = data.difficulty || '';
            diffEl.className = 'role-pill ' + (diffClassMap[data.difficulty] || 'pt');

            
            // Video
            const videoWrap = document.getElementById('modalVideoWrap');
            const videoFrame = document.getElementById('modalVideo');

            if (data.video) {
                const videoUrl = new URL(data.video);
                const videoId = videoUrl.pathname.split('/').pop();

                videoFrame.src =
                    `https://www.youtube.com/embed/${videoId}?autoplay=1&mute=1&loop=1&playlist=${videoId}`;

                videoWrap.style.display = 'block';
            } else {
                videoFrame.src = '';
                videoWrap.style.display = 'none';
            }


            // Instructions
            const instWrap = document.getElementById('modalInstructionsWrap');
            const instEl = document.getElementById('modalInstructions');
            if (data.instructions) {
                instEl.innerText = data.instructions;
                instWrap.style.display = 'block';
            } else {
                instEl.innerText = '';
                instWrap.style.display = 'none';
            }

            modal.classList.add('open');
            modal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
        };

        const closeModal = () => {
            modal.classList.remove('open');
            modal.setAttribute('aria-hidden', 'true');
            document.getElementById('modalVideo').src = ''; // stop playback
            document.body.style.overflow = '';
        };

        // Open on card click (but not when clicking admin controls)
        document.querySelectorAll('.exercise-card').forEach(card => {
            const activate = (e) => {
                if (e.target.closest('[data-no-modal]') || e.target.closest('form') || e.target.closest('button') || e.target.closest('details') || e.target.closest('a')) {
                    return;
                }
                try {
                    const data = JSON.parse(card.getAttribute('data-exercise'));
                    openModal(data);
                } catch (err) {
                    console.error('Modal data parse error', err);
                }
            };
            card.addEventListener('click', activate);
            card.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); activate(e); }
            });
        });

        // Close handlers
        modal.querySelectorAll('[data-close-modal]').forEach(el => el.addEventListener('click', closeModal));
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && modal.classList.contains('open')) closeModal();
        });
    }

    // ========================================================================
    // EDIT EXERCISE MODAL (admin)
    // ========================================================================
    const editModal = document.getElementById('editExerciseModal');

    if (editModal) {
        const openEdit = (data) => {
            document.getElementById('edit_exercise_id').value = data.id || '';
            document.getElementById('edit_name').value = data.name || '';
            document.getElementById('edit_muscle_group').value = data.muscle_group || '';
            document.getElementById('edit_difficulty').value = data.difficulty || 'Beginner';
            document.getElementById('edit_equipment').value = (data.equipment === 'None' ? '' : (data.equipment || ''));
            document.getElementById('edit_video_url').value = data.video_url || '';
            document.getElementById('edit_description').value = data.description || '';
            document.getElementById('edit_instructions').value = data.instructions || '';

            editModal.classList.add('open');
            editModal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
        };

        const closeEdit = () => {
            editModal.classList.remove('open');
            editModal.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';
        };

        document.querySelectorAll('.edit-exercise-btn').forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                const card = btn.closest('.exercise-card');
                if (!card) return;
                try {
                    openEdit(JSON.parse(card.getAttribute('data-exercise')));
                } catch (err) {
                    console.error('Edit modal data parse error', err);
                }
            });
        });

        editModal.querySelectorAll('[data-close-edit]').forEach(el => el.addEventListener('click', closeEdit));
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && editModal.classList.contains('open')) closeEdit();
        });
    }

});