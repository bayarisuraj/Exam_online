function markAttendance(studentId, courseId, status) {
    const today = new Date().toISOString().split('T')[0];

    fetch('/school-system/lecturer/ajax/mark_attendance.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: `student_id=${studentId}&course_id=${courseId}&date=${today}&status=${status}`
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                alert("✅ Attendance saved");
            } else {
                alert("❌ " + data.message);
            }
        })
        .catch(err => {
            console.error(err);
            alert("Error connecting to server");
        });
}