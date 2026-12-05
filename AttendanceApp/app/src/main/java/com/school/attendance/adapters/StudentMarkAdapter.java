package com.school.attendance.adapters;

import android.view.LayoutInflater;
import android.view.View;
import android.view.ViewGroup;
import android.widget.ImageView;
import android.widget.TextView;

import androidx.annotation.NonNull;
import androidx.core.content.ContextCompat;
import androidx.recyclerview.widget.RecyclerView;

import com.school.attendance.R;
import com.school.attendance.models.Student;

import java.util.ArrayList;
import java.util.List;
import java.util.Map;

/**
 * The marking list (step 2). Each row: avatar, name, ID, and a ✓ / ✗ / 📄 switch.
 * Tapping the row goes Present → Absent → Permission; the three buttons set it directly.
 * The marks live in MarkAttendanceActivity (statuses map); this adapter only shows them.
 */
public class StudentMarkAdapter extends RecyclerView.Adapter<StudentMarkAdapter.StudentViewHolder> {

    public interface OnMark {
        void onMark(Student student, String newStatus);
    }

    private final List<Student> visible = new ArrayList<>();
    private final Map<Integer, String> statuses;
    private final boolean khmer;
    private final OnMark listener;

    public StudentMarkAdapter(Map<Integer, String> statuses, boolean khmer, OnMark listener) {
        this.statuses = statuses;
        this.khmer = khmer;
        this.listener = listener;
    }

    public void show(List<Student> students) {
        visible.clear();
        visible.addAll(students);
        notifyDataSetChanged();
    }

    @NonNull
    @Override
    public StudentViewHolder onCreateViewHolder(@NonNull ViewGroup parent, int viewType) {
        return new StudentViewHolder(LayoutInflater.from(parent.getContext()).inflate(R.layout.item_student_mark, parent, false));
    }

    @Override
    public void onBindViewHolder(@NonNull StudentViewHolder h, int position) {
        Student student = visible.get(position);
        String status = statuses.get(student.getId());
        boolean absent = Student.ABSENT.equals(status);
        boolean permission = Student.PERMISSION.equals(status);
        boolean away = absent || permission;
        android.content.Context c = h.itemView.getContext();
        int awayText = permission ? R.color.warning_text : R.color.absent_text;

        h.txtName.setText(student.displayName(khmer));
        com.school.attendance.config.Ui.showStudentPhoto(h.imgAvatar, h.txtAvatar, student, absent);
        h.txtAvatar.setBackgroundResource(away ? (permission ? R.drawable.bg_avatar_permission : R.drawable.bg_avatar_absent) : R.drawable.bg_avatar_present);
        h.txtAvatar.setTextColor(ContextCompat.getColor(c, away ? awayText : R.color.brand));
        h.txtSub.setText(away ? student.getStudentCode() + " · " + c.getString(Student.statusLabel(status)) : student.getStudentCode());
        h.txtSub.setTextColor(ContextCompat.getColor(c, away ? awayText : R.color.text_muted));
        h.row.setBackgroundResource(absent ? R.drawable.bg_row_absent : permission ? R.drawable.bg_row_permission : android.R.color.transparent);

        // The chosen button is coloured (✓ green, ✗ red, 📄 amber); the others stay grey
        paint(c, h.btnPresent, !away, R.drawable.bg_seg_present);
        paint(c, h.btnAbsent, absent, R.drawable.bg_seg_absent);
        paint(c, h.btnPermission, permission, R.drawable.bg_seg_permission);

        // Tapping the row: Present → Absent → Permission → Present
        String next = absent ? Student.PERMISSION : permission ? Student.PRESENT : Student.ABSENT;
        h.row.setOnClickListener(v -> listener.onMark(student, next));
        h.btnPresent.setOnClickListener(v -> listener.onMark(student, Student.PRESENT));
        h.btnAbsent.setOnClickListener(v -> listener.onMark(student, Student.ABSENT));
        h.btnPermission.setOnClickListener(v -> listener.onMark(student, Student.PERMISSION));
        h.divider.setVisibility(position == visible.size() - 1 ? View.GONE : View.VISIBLE);
    }

    private static void paint(android.content.Context c, ImageView button, boolean chosen, int background) {
        button.setBackgroundResource(chosen ? background : 0);
        button.setColorFilter(ContextCompat.getColor(c, chosen ? R.color.white : R.color.text_muted));
    }

    @Override
    public int getItemCount() {
        return visible.size();
    }

    static class StudentViewHolder extends RecyclerView.ViewHolder {
        final View row, divider;
        final TextView txtAvatar, txtName, txtSub;
        final ImageView btnPresent, btnAbsent, btnPermission, imgAvatar;

        StudentViewHolder(@NonNull View view) {
            super(view);
            row = view.findViewById(R.id.rowStudent);
            divider = view.findViewById(R.id.divider);
            txtAvatar = view.findViewById(R.id.txtAvatar);
            imgAvatar = view.findViewById(R.id.imgAvatar);
            txtName = view.findViewById(R.id.txtName);
            txtSub = view.findViewById(R.id.txtSub);
            btnPresent = view.findViewById(R.id.btnPresent);
            btnAbsent = view.findViewById(R.id.btnAbsent);
            btnPermission = view.findViewById(R.id.btnPermission);
        }
    }
}
