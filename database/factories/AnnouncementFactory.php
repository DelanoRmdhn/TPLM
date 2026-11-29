<?php

namespace Database\Factories;

use App\Models\Announcement;
use App\Models\Classroom;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Pengumuman oleh guru pengajar kelas, komentar menyala.
 *
 * @extends Factory<Announcement>
 */
class AnnouncementFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'classroom_id' => Classroom::factory(),
            'author_id' => fn (array $attrs) => Classroom::find($attrs['classroom_id'])->teacher_id,
            'body' => 'Besok bawa penggaris dan buku tulis kotak, ya.',
            'comments_enabled' => true,
        ];
    }

    public function commentsDisabled(): static
    {
        return $this->state(['comments_enabled' => false]);
    }
}
