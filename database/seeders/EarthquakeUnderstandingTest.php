<?php

namespace Database\Seeders;

use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Instrument III: the Earthquake Conceptual Understanding Test (ECUT), a 30-item
 * test adapted from the Geoscience Concept Inventory (Libarkin and Anderson, 2005)
 * for Grade 11 General Science, Third Term, Weeks 6-7. The course gives it twice:
 * as a pre-test in the instrument's own order, and as a post-test with the same
 * items with both the questions and their choices shuffled.
 */
class EarthquakeUnderstandingTest
{
    /** Fixed so every re-seed produces the same post-test. */
    private const POST_TEST_SEED = 20260611;

    private const REPORT = "Earthquake Record\nMagnitude: 6.2 · Focal Depth: 18 km\nReported shaking: Iligan City — PEIS VI · Cagayan de Oro City — PEIS V · Malaybalay City — PEIS IV · Davao City — PEIS III\n(The data are simulated for assessment purposes.)\n\n";

    /**
     * The items as printed: question, choices A to D, and the index of the keyed answer.
     *
     * @return array<int, array{0: string, 1: array<int, string>, 2: int}>
     */
    public static function items(): array
    {
        return [
            ['Two blocks of rock along a fault remain locked while tectonic forces continue to act on them. What best explains how this situation can eventually produce an earthquake?', [
                'The epicenter stores seismic waves until the rocks begin to move.',
                'Stress accumulates until resistance along the fault is overcome, causing sudden slip and energy release.',
                'The rocks continuously release all accumulated energy while remaining locked.',
                'Seismic waves create tectonic forces that push the rocks apart.',
            ], 1],
            ['A section of Earth’s crust is being pulled apart. Which combination of stress and fault movement is most consistent with this situation?', [
                'Compression → reverse fault',
                'Shear → reverse fault',
                'Tension → normal fault',
                'Compression → strike-slip fault',
            ], 2],
            ['Two crustal blocks are being pushed toward each other. If the accumulated stress causes movement along a fault, which type of fault is most likely to develop?', [
                'Normal fault',
                'Reverse fault',
                'Strike-slip fault',
                'Transform boundary',
            ], 1],
            ['Along a fault, two blocks of rock are subjected mainly to forces that cause them to move horizontally past one another. Which interpretation is most appropriate?', [
                'Tension is producing a normal fault.',
                'Compression is producing a reverse fault.',
                'Shear is producing a strike-slip fault.',
                'Compression is producing a normal fault.',
            ], 2],
            ['An earthquake rupture begins 15 km beneath Earth’s surface. A point on the surface lies directly above the place where the rupture started. Which statement correctly describes these locations?', [
                'The underground point is the epicenter, while the surface point is the focus.',
                'Both points are epicenters because they belong to the same earthquake.',
                'The underground point is the focus, while the surface point is the epicenter.',
                'The surface point is the fault, while the underground point is the magnitude.',
            ], 2],
            ['Which sequence best represents the process that produces many tectonic earthquakes?', [
                'Seismic waves → fault formation → tectonic movement → stress → earthquake',
                'Tectonic movement → stress accumulation → elastic deformation → sudden fault slip → energy release',
                'Epicenter formation → stress → plate movement → ground shaking → fault slip',
                'Ground shaking → fault movement → stress accumulation → tectonic movement → energy release',
            ], 1],
            ['People several kilometers away from an earthquake source feel the ground shake even though the fault did not move beneath their location. What best explains this?', [
                'The focus moved toward their location underground.',
                'The epicenter expanded across the Earth’s surface.',
                'Seismic waves carried energy away from the earthquake source.',
                'The earthquake’s magnitude traveled from the source to their location.',
            ], 2],
            ['A seismic station detects Wave X before Wave Y. Tests show that Wave X can pass through both solid and liquid material, while Wave Y cannot travel through liquid. Which identification is correct?', [
                'X is a P wave; Y is an S wave.',
                'X is an S wave; Y is a P wave.',
                'X is a Love wave; Y is a Rayleigh wave.',
                'X is a surface wave; Y is a P wave.',
            ], 0],
            ['A student says, “S waves are called secondary waves because they are produced only after P waves have stopped.” What is the best correction?', [
                'S waves are produced at the epicenter rather than the focus.',
                'S waves are called secondary because they travel more slowly and normally arrive after P waves.',
                'S waves form only when P waves reach Earth’s surface.',
                'S waves are aftershocks generated by P waves.',
            ], 1],
            ['During an earthquake, a surface wave moves the ground mainly from side to side in a horizontal direction. Which wave is being described?', [
                'P wave',
                'S wave',
                'Love wave',
                'Rayleigh wave',
            ], 2],
            ['Another surface wave produces a rolling motion in which ground particles move in an elliptical pattern. Which wave best matches this observation?', [
                'Rayleigh wave',
                'Love wave',
                'P wave',
                'S wave',
            ], 0],
            ['A seismogram from one station shows a P-wave arrival followed several seconds later by an S-wave arrival. What can be concluded from this observation?', [
                'The P and S waves came from different earthquakes.',
                'The S wave traveled faster because it arrived later.',
                'P waves travel faster than S waves, producing different arrival times.',
                'The P wave originated at the epicenter while the S wave originated at the focus.',
            ], 2],
            ['Why does the Philippines experience frequent earthquakes?', [
                'Its many islands repeatedly collide with one another.',
                'It lies in a tectonically active region influenced by interacting plates, active faults, and subduction zones.',
                'Tropical storms regularly cause tectonic plates beneath the Philippines to move.',
                'Most Philippine mountains continuously generate seismic waves.',
            ], 1],
            ['A learner claims, “Every earthquake in the Philippines is caused by movement along the Philippine Fault.” Which evidence best challenges this statement?', [
                'The Philippine Fault crosses several parts of the country.',
                'Earthquakes can also originate from other active faults and offshore subduction zones associated with trenches.',
                'Some earthquakes have small magnitudes.',
                'Earthquakes occur during different months of the year.',
            ], 1],
            ['The Philippine Fault is primarily characterized by blocks of crust moving mostly horizontally past one another. Which type of faulting does this describe?', [
                'Normal faulting',
                'Reverse faulting',
                'Strike-slip faulting',
                'Thrust faulting',
            ], 2],
            ['A strong earthquake occurs offshore near a major Philippine trench. Which explanation best connects the earthquake with the tectonic setting?', [
                'Ocean water pushes downward and breaks the crust.',
                'Movement associated with plate convergence and subduction can generate earthquakes along the plate boundary.',
                'The trench stores seismic waves until enough water pressure develops.',
                'Offshore earthquakes occur independently of tectonic plate movement.',
            ], 1],
            ['Earthquake locations plotted on a Philippine map tend to occur near several faults, trenches, and plate-boundary regions. What does this pattern most strongly suggest?', [
                'Philippine earthquakes are randomly distributed.',
                'Earthquake occurrence is related to active tectonic structures.',
                'Only populated places experience earthquakes.',
                'Faults form only after earthquakes have occurred.',
            ], 1],
            ['Luzon, Visayas, and Mindanao can all experience earthquakes even though they are separated by bodies of water. Which explanation is most scientifically appropriate?', [
                'Seawater transfers earthquakes from one island to another.',
                'The entire archipelago is situated within a complex tectonic region containing multiple earthquake-generating structures.',
                'Earthquakes begin beneath whichever island is closest to the equator.',
                'The Philippine Fault is the only structure capable of affecting all three island groups.',
            ], 1],
            [self::REPORT.'A learner concludes that Iligan City experienced a larger-magnitude earthquake than Davao City because its reported intensity was higher. Which interpretation is correct?', [
                'Iligan experienced magnitude VI while Davao experienced magnitude III.',
                'Each city experienced a different magnitude depending on the shaking.',
                'The earthquake has one magnitude, while intensity can vary among locations.',
                'Magnitude automatically becomes smaller as seismic waves travel farther.',
            ], 2],
            [self::REPORT.'What does the value Magnitude 6.2 primarily describe?', [
                'The size of the earthquake event',
                'The degree of shaking experienced only in Iligan City',
                'The distance between the focus and epicenter',
                'The amount of damage that must occur in every location',
            ], 0],
            [self::REPORT.'What do the different PEIS values reported by the four cities represent?', [
                'Four different earthquakes',
                'Different depths of the same fault',
                'Different degrees of shaking and observed effects at particular locations',
                'Four measurements of the earthquake’s magnitude',
            ], 2],
            ['Two earthquakes have similar magnitudes, but Earthquake A has a shallower focus than Earthquake B. Why might their effects at the surface differ?', [
                'Focal depth can influence how seismic energy reaches the surface.',
                'A shallow earthquake has no seismic waves.',
                'Deep earthquakes always have greater intensity everywhere.',
                'Magnitude and depth are two names for the same measurement.',
            ], 0],
            ['A magnitude 7 earthquake is compared with a magnitude 6 earthquake. Which statement best represents the magnitude scale?', [
                'Magnitude 7 represents exactly one unit more shaking everywhere.',
                'The magnitude scale is logarithmic, so an increase of one magnitude unit represents a large increase in recorded wave amplitude and energy release.',
                'Magnitude 7 means the earthquake lasts exactly seven minutes.',
                'Magnitude 6 and magnitude 7 earthquakes release nearly identical amounts of energy.',
            ], 1],
            ['Several smaller earthquakes occur after a large earthquake in the same general area while the crust adjusts following the main rupture. These events are best interpreted as:', [
                'Epicenters',
                'Foreshocks',
                'Aftershocks',
                'Intensities',
            ], 2],
            ['After an earthquake, investigators observe that a road crossing an active fault has been displaced, with the ground on opposite sides shifted relative to each other. Which effect best explains this observation?', [
                'Liquefaction',
                'Ground rupture',
                'Ground shaking',
                'Tsunami',
            ], 1],
            ['During strong earthquake shaking, a steep slope collapses and large amounts of rock and soil move downslope. Which earthquake-related hazard occurred?', [
                'Liquefaction',
                'Ground rupture',
                'Earthquake-induced landslide',
                'Elastic rebound',
            ], 2],
            ['After strong shaking, water and sand rise through cracks in an area composed of loose, water-saturated sediment. Which process best explains the observation?', [
                'Ground rupture, because all surface cracks are caused directly by fault displacement',
                'Liquefaction, because saturated loose sediment can temporarily lose strength during strong shaking',
                'Landsliding, because all earthquake movement occurs downslope',
                'Elastic rebound, because water is released when rocks return to their original shape',
            ], 1],
            ['Two communities are approximately the same distance from an earthquake source. Community A is built on firm rock, while Community B is underlain by soft, loose sediment. Community B experiences stronger shaking. Which explanation is most reasonable?', [
                'Local ground conditions can influence the shaking experienced at a location.',
                'Community B experienced a different earthquake magnitude.',
                'Firm rock prevents seismic waves from arriving at Community A.',
                'Earthquake intensity depends only on population size.',
            ], 0],
            ['A strong undersea earthquake occurs near a subduction zone. Which condition would be most relevant when evaluating whether the earthquake could generate a tsunami?', [
                'Whether the earthquake produced significant displacement of the seafloor',
                'Whether buildings near the epicenter were painted recently',
                'Whether the earthquake occurred during high tide',
                'Whether P waves arrived before S waves',
            ], 0],
            ['Following a strong earthquake, which statement best explains why communities need information about both the earthquake source and local environmental conditions?', [
                'All locations experience identical effects during the same earthquake.',
                'Earthquake hazards depend only on magnitude.',
                'Earthquake effects can vary because shaking and secondary hazards are influenced by factors such as distance, depth, ground conditions, slopes, and coastal setting.',
                'Local conditions determine the earthquake’s magnitude.',
            ], 2],
        ];
    }

    /**
     * The pre-test: the items and choices in the instrument's own order.
     *
     * @return array<int, array{0: string, 1: array<int, array{0: string, 1: bool}>}>
     */
    public static function preTest(): array
    {
        return array_map(fn (array $item): array => self::question(...$item), self::items());
    }

    /**
     * The post-test: the same items, with the questions and each question's choices in a different order.
     *
     * @return array<int, array{0: string, 1: array<int, array{0: string, 1: bool}>}>
     */
    public static function postTest(): array
    {
        $randomizer = new Randomizer(new Mt19937(self::POST_TEST_SEED));

        return array_map(function (array $item) use ($randomizer): array {
            [$text, $options] = self::question(...$item);

            return [$text, $randomizer->shuffleArray($options)];
        }, $randomizer->shuffleArray(self::items()));
    }

    /**
     * @param  array<int, string>  $choices
     * @return array{0: string, 1: array<int, array{0: string, 1: bool}>}
     */
    private static function question(string $text, array $choices, int $answer): array
    {
        return [$text, array_map(fn (string $choice, int $i): array => [$choice, $i === $answer], $choices, array_keys($choices))];
    }
}
