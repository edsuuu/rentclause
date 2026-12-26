<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\InspectionKind;
use App\Models\Inspection;
use App\Models\Lease;
use App\Models\User;
use App\Services\Inspections\ManageInspection;
use Illuminate\Database\Seeder;

/**
 * A vistoria de entrada do sobrado, aceita pelo locador e esperando a moradora.
 */
final class InspectionSeeder extends Seeder
{
    public function __construct(private readonly ManageInspection $manageInspection) {}

    public function run(): void
    {
        $lease = Lease::query()->whereRelation('property', 'name', PropertySeeder::RENTED)->firstOrFail();
        if ($lease->inspections()->exists()) {
            return;
        }

        $landlord = $lease->landlord()->firstOrFail();
        $inspection = $this->fill($lease, InspectionKind::Entry, $landlord, [
            'Sala' => ['Pintura nova. Um risco no rodapé, perto da porta.', '#d9c7a3', false],
            'Cozinha' => ['Azulejos inteiros. Torneira sem vazamento.', '#b9c9c2', false],
        ]);
        $this->manageInspection->accept($inspection, $inspection->revision, $landlord);
    }

    /**
     * @param  array<string, array{string, string, bool}>  $rooms  nome => [descrição, cor da parede, se tem mancha]
     */
    public function fill(Lease $lease, InspectionKind $kind, User $author, array $rooms): Inspection
    {
        $inspection = $this->manageInspection->start($lease, $kind, $author);
        foreach ($rooms as $name => [$notes, $wall, $isStained]) {
            $room = $inspection->rooms()->where('name', $name)->first() ?? $this->manageInspection->addRoom($inspection, $name);
            $this->manageInspection->addPhoto($room, self::roomPhoto($wall, $isStained), $author);
            $this->manageInspection->describeRoom($room, $notes);
        }

        return $inspection->refresh();
    }

    /**
     * Desenho simples de um cômodo, no lugar de foto de alguém.
     */
    public static function roomPhoto(string $wall, bool $isStained): string
    {
        $image = imagecreatetruecolor(1200, 900);
        $color = fn (string $hex): int => (int) imagecolorallocate($image, ...array_map(fn (string $pair): int => min(255, max(0, (int) hexdec($pair))), mb_str_split(mb_substr($hex, 1), 2)));
        imagefilledrectangle($image, 0, 0, 1200, 640, $color($wall));
        imagefilledrectangle($image, 0, 640, 1200, 900, $color('#8a6242'));
        imagefilledrectangle($image, 0, 620, 1200, 645, $color('#fbf6e9'));
        imagefilledrectangle($image, 420, 130, 780, 430, $color('#fbf6e9'));
        imagefilledrectangle($image, 440, 150, 590, 410, $color('#a9c8d6'));
        imagefilledrectangle($image, 610, 150, 760, 410, $color('#a9c8d6'));
        if ($isStained) {
            imagefilledellipse($image, 1010, 300, 210, 260, $color('#8c7a5b'));
            imagefilledellipse($image, 960, 380, 130, 150, $color('#8c7a5b'));
        }
        ob_start();
        imagejpeg($image, null, 85);

        return (string) ob_get_clean();
    }
}
