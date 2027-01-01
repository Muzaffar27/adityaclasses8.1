<?php

namespace App\Services;

class ScienceFoundationPracticeQuestions
{
    public function supports(string $rule): bool
    {
        return in_array($rule, ['physics_measurement', 'physics_motion', 'chemistry_states', 'chemistry_air', 'chemistry_atoms', 'chemistry_language'], true);
    }

    public function question(string $rule, int $n): array
    {
        return match ($rule) {
            'physics_measurement' => $this->measurement($n),
            'physics_motion' => $this->motion($n),
            'chemistry_atoms' => $this->atoms($n),
            'chemistry_states' => $this->choice($this->states(), $n),
            'chemistry_air' => $this->choice($this->air(), $n),
            'chemistry_language' => $this->choice($this->language(), $n),
        };
    }

    private function language(): array
    {
        return [
            ['What is the chemical symbol for sodium?', 'Na', 'S', 'N', 'So'],
            ['What is the chemical symbol for potassium?', 'K', 'P', 'Po', 'Pt'],
            ['What is the chemical symbol for calcium?', 'Ca', 'C', 'Cl', 'Cu'],
            ['What is the chemical symbol for magnesium?', 'Mg', 'Mn', 'M', 'Ma'],
            ['What is the chemical symbol for iron?', 'Fe', 'I', 'Ir', 'F'],
            ['What is the chemical symbol for copper?', 'Cu', 'Co', 'C', 'Ca'],
            ['What is the chemical symbol for silver?', 'Ag', 'Si', 'S', 'Al'],
            ['What is the chemical symbol for chlorine?', 'Cl', 'C', 'Cr', 'Ca'],
            ['What is the chemical symbol for sulfur?', 'S', 'Si', 'Sr', 'Sc'],
            ['What is the chemical symbol for nitrogen?', 'N', 'Na', 'Ne', 'Ni'],
            ['What is the usual valency of hydrogen in simple compounds?', '1', '2', '3', '4'],
            ['What is the usual valency of oxygen in simple compounds?', '2', '1', '3', '4'],
            ['What is the usual valency of sodium in ionic compounds?', '1', '2', '3', '4'],
            ['What is the usual valency of magnesium in ionic compounds?', '2', '1', '3', '4'],
            ['What is the usual valency of aluminium in ionic compounds?', '3', '1', '2', '4'],
            ['What is the usual valency of carbon in methane?', '4', '1', '2', '3'],
            ['What is the valency of chlorine in sodium chloride?', '1', '2', '3', '4'],
            ['What is the formula of magnesium chloride?', 'MgCl₂', 'MgCl', 'Mg₂Cl', 'MgCl₃'],
            ['What is the formula of calcium oxide?', 'CaO', 'Ca₂O', 'CaO₂', 'Ca₂O₃'],
            ['What is the formula of aluminium oxide?', 'Al₂O₃', 'AlO', 'AlO₂', 'Al₃O₂'],
            ['What is the formula of water?', 'H₂O', 'HO', 'H₂O₂', 'HO₂'],
            ['What is the formula of elemental hydrogen gas?', 'H₂', 'H', 'H₃', 'He'],
            ['What is the formula of elemental oxygen gas under ordinary conditions?', 'O₂', 'O', 'O₃', 'O₄'],
            ['What is the formula of elemental nitrogen gas?', 'N₂', 'N', 'N₃', 'Ne'],
            ['What is the formula of elemental chlorine gas?', 'Cl₂', 'Cl', 'Cl₃', 'C₂'],
            ['What is the formula of elemental fluorine gas?', 'F₂', 'F', 'F₃', 'Fe'],
            ['What is the formula of elemental bromine molecules?', 'Br₂', 'Br', 'Br₃', 'B₂'],
            ['What is the formula of elemental iodine molecules?', 'I₂', 'I', 'I₃', 'In'],
            ['How many atoms make up one diatomic molecule?', '2', '1', '3', '4'],
            ['Which element exists as individual atoms in its usual gaseous state?', 'Helium', 'Hydrogen', 'Nitrogen', 'Oxygen'],
        ];
    }

    private function measurement(int $n): array
    {
        $a = $n + 3; $b = 2 + $n % 7;
        return match ($n % 5) {
            0 => ["Convert $a cm to metres.", $a / 100, 'Divide centimetres by 100.'],
            1 => ["A measuring cylinder reads $a mL before an object is submerged and ".($a + $b)." mL afterwards. Find the object's volume in cm³.", $b, 'Volume is the difference in readings; 1 mL = 1 cm³.'],
            2 => ["A pendulum completes 20 oscillations in ".(20 * $a / 10)." seconds. Find its period in seconds.", $a / 10, 'Period = total time / number of oscillations.'],
            3 => ["A balance reading is $a g with a positive zero error of $b g. Find the corrected mass in grams.", $a - $b, 'Subtract the positive zero error from the reading.'],
            4 => ["A rectangular block measures $a cm by $b cm by 4 cm. Find its volume in cm³.", $a * $b * 4, 'Multiply length, width and height.'],
        };
    }

    private function motion(int $n): array
    {
        $speed = $n + 4; $time = 2 + $n % 7; $acceleration = 1 + $n % 5;
        return match ($n % 4) {
            0 => ['An object travels '.($speed * $time)." metres in $time seconds. Find its average speed in m/s.", $speed, 'Speed = distance / time.'],
            1 => ["An object moves at constant speed $speed m/s for $time seconds. Find the distance travelled in metres.", $speed * $time, 'Distance = speed × time.'],
            2 => ["An object accelerates uniformly from $speed m/s to ".($speed + $acceleration * $time)." m/s in $time seconds. Find its acceleration in m/s².", $acceleration, 'Acceleration = change in velocity / time.'],
            3 => ["On a speed-time graph, the speed increases uniformly from zero to $speed m/s over $time seconds. Find the distance in metres.", $speed * $time / 2, 'Area of the triangle under the graph = ½ × time × final speed.'],
        };
    }

    private function atoms(int $n): array
    {
        // Atomic numbers and common mass numbers of the first 20 elements.
        $elements = [[1,1],[2,4],[3,7],[4,9],[5,11],[6,12],[7,14],[8,16],[9,19],[10,20],[11,23],[12,24],[13,27],[14,28],[15,31],[16,32],[17,35],[18,40],[19,39],[20,40]];
        [$z, $a] = $elements[($n - 1) % count($elements)];
        if ($n % 3 === 0) return ["An atom has atomic number $z and mass number $a. How many neutrons does it contain?", $a - $z, 'Mass number − atomic number = '.($a - $z).'.'];
        if ($n % 3 === 1) return ["A neutral atom has atomic number $z and mass number $a. How many electrons does it contain?", $z, 'A neutral atom has equal numbers of electrons and protons.'];
        return ["An atom has $z protons and ".($a - $z)." neutrons. Find its mass number.", $a, 'Mass number = protons + neutrons.'];
    }

    private function choice(array $facts, int $n): array
    {
        $fact = $facts[($n - 1) % count($facts)];
        [$prompt, $correct] = $fact;
        $options = array_slice($fact, 2);
        $position = ($n - 1) % 4;
        array_splice($options, $position, 0, [$correct]);
        foreach ($options as $i => &$option) $option = ($i + 1).') '.$option;
        unset($option);
        return [$prompt.' Enter the correct option number. '.implode(' | ', $options), $position + 1, $correct.'.'];
    }

    private function states(): array
    {
        return [
            ['Which state has a fixed shape and volume?', 'Solid', 'Liquid', 'Gas', 'Vapour'],
            ['Which state has fixed volume but takes the shape of its container?', 'Liquid', 'Gas', 'Solid', 'Vacuum'],
            ['Which state spreads to fill its entire container?', 'Gas', 'Solid', 'Liquid', 'Ice'],
            ['Which state is generally most easily compressed?', 'Gas', 'Liquid', 'Solid', 'Crystal'],
            ['How are particles arranged in a typical solid?', 'Close together', 'Very widely separated', 'Only at the surface', 'In a vacuum'],
            ['How do particles in a solid move?', 'Vibrate about fixed positions', 'Move freely throughout the container', 'Stay completely motionless', 'Become larger'],
            ['How do particles in a liquid move?', 'Slide past one another', 'Remain fixed in position', 'Never collide', 'Disappear'],
            ['How do gas particles move?', 'Rapidly and randomly', 'Only downwards', 'Only in circles', 'In fixed positions'],
            ['What happens to average particle kinetic energy when temperature increases?', 'It increases', 'It decreases', 'It is always zero', 'Particles disappear'],
            ['What is the change from solid to liquid called?', 'Melting', 'Freezing', 'Condensation', 'Sublimation'],
            ['What is the change from liquid to solid called?', 'Freezing', 'Boiling', 'Melting', 'Evaporation'],
            ['What is the change from gas to liquid called?', 'Condensation', 'Melting', 'Sublimation', 'Boiling'],
            ['What is the direct change from solid to gas called?', 'Sublimation', 'Melting', 'Freezing', 'Condensation'],
            ['What is the direct change from gas to solid called?', 'Deposition', 'Boiling', 'Evaporation', 'Melting'],
            ['Where does evaporation occur in a liquid?', 'At the surface', 'Only at the bottom', 'Only in bubbles', 'Only inside solid particles'],
            ['Where does boiling occur in a liquid at its boiling point?', 'Throughout the liquid', 'Only at the surface', 'Only in the solid', 'Outside the container only'],
            ['Which change absorbs energy from the surroundings?', 'Melting', 'Freezing', 'Condensation', 'Deposition'],
            ['Which change releases energy to the surroundings?', 'Freezing', 'Melting', 'Evaporation', 'Sublimation'],
            ['What happens to temperature during the melting of a pure solid at constant pressure?', 'It stays constant until melting is complete', 'It always falls rapidly', 'It doubles instantly', 'It becomes zero'],
            ['What is supplied energy used for during melting?', 'Overcoming some attractions between particles', 'Making new elements', 'Destroying atoms', 'Increasing particle size'],
            ['What causes pressure of a gas in a sealed container?', 'Particle collisions with the container walls', 'Particles settling at the bottom only', 'A fixed particle arrangement', 'Loss of all particle movement'],
            ['A sealed gas at constant volume is heated. What happens to pressure?', 'It increases', 'It decreases to zero', 'It stays constant', 'It always halves'],
            ['A fixed amount of gas is compressed at constant temperature. What happens to pressure?', 'It increases', 'It decreases', 'It stays constant', 'It becomes negative'],
            ['What happens to the volume of a fixed amount of gas when it is heated at constant pressure?', 'It increases', 'It decreases', 'It stays constant', 'It becomes zero'],
            ['Which process explains perfume spreading across a room?', 'Diffusion', 'Freezing', 'Condensation', 'Deposition'],
            ['What happens to diffusion rate when temperature increases?', 'It generally increases', 'It always stops', 'It becomes negative', 'It always decreases'],
            ['Why does evaporation cool the remaining liquid?', 'Higher-energy particles escape', 'All particles stop moving', 'New solid particles form', 'Lower-energy particles escape exclusively'],
            ['Which condition increases the evaporation rate of water?', 'A larger exposed surface area', 'A smaller exposed surface area', 'Lower temperature only', 'Higher humidity only'],
            ['Does a physical change of state change the chemical identity of a pure substance?', 'No', 'Always', 'Only when melting', 'Only when freezing'],
            ['What is the temperature at which a pure solid melts at a stated pressure?', 'Melting point', 'Boiling point', 'Density', 'Mass'],
        ];
    }

    private function air(): array
    {
        return [
            ['Which gas forms about 78% of dry air?', 'Nitrogen', 'Oxygen', 'Carbon dioxide', 'Argon'],
            ['Which gas forms about 21% of dry air?', 'Oxygen', 'Nitrogen', 'Carbon dioxide', 'Helium'],
            ['Which noble gas is the most abundant in air?', 'Argon', 'Helium', 'Neon', 'Krypton'],
            ['Which atmospheric gas supports combustion?', 'Oxygen', 'Nitrogen', 'Argon', 'Helium'],
            ['Which atmospheric gas is required for aerobic respiration?', 'Oxygen', 'Argon', 'Helium', 'Neon'],
            ['Which gas do plants absorb during photosynthesis?', 'Carbon dioxide', 'Oxygen', 'Argon', 'Helium'],
            ['Which gas is produced by complete combustion of carbon?', 'Carbon dioxide', 'Hydrogen', 'Ammonia', 'Argon'],
            ['Which poisonous gas can form during incomplete combustion of carbon fuels?', 'Carbon monoxide', 'Argon', 'Oxygen', 'Nitrogen'],
            ['Which gas is a major greenhouse gas released by burning fossil fuels?', 'Carbon dioxide', 'Argon', 'Nitrogen', 'Helium'],
            ['Which greenhouse gas is associated with livestock and landfills?', 'Methane', 'Oxygen', 'Argon', 'Neon'],
            ['What type of radiation do greenhouse gases absorb and re-emit?', 'Infrared radiation', 'Sound waves', 'Only visible light', 'Radioactive particles'],
            ['What is global warming?', 'Long-term rise in Earth’s average surface temperature', 'A single hot afternoon', 'Daily weather changes', 'Cooling of all oceans'],
            ['What does climate change describe?', 'Long-term changes in climate patterns', 'Only the temperature at noon', 'Only one rainfall event', 'The daily tide'],
            ['Which activity reduces fossil fuel carbon emissions?', 'Replacing fossil electricity with wind power', 'Burning more coal', 'Increasing petrol use', 'Burning more diesel'],
            ['Which process can remove carbon dioxide from the atmosphere?', 'Photosynthesis', 'Combustion', 'Respiration', 'Decomposition'],
            ['Which change is a likely consequence of sustained global warming?', 'Rising mean sea level', 'Permanent worldwide snow cover', 'No weather variation', 'Elimination of evaporation'],
            ['What is eutrophication?', 'Excess nutrient enrichment of water', 'Removal of all water nutrients', 'Distillation of salt water', 'Complete freezing of a lake'],
            ['Which nutrients commonly cause eutrophication?', 'Nitrates and phosphates', 'Oxygen and argon', 'Helium and neon', 'Hydrogen and nitrogen gas only'],
            ['Which activity can contribute nutrients to waterways?', 'Fertiliser runoff from fields', 'Collecting rainwater in a clean tank', 'Installing solar panels', 'Measuring soil temperature'],
            ['What can develop rapidly in nutrient-rich water?', 'Algal bloom', 'Glacier', 'Volcanic rock', 'Pure oxygen layer'],
            ['What often happens to sunlight below a dense algal bloom?', 'Less sunlight reaches submerged plants', 'All sunlight increases', 'Light travels infinitely far', 'Sunlight becomes sound'],
            ['What happens when bacteria decompose large quantities of dead algae?', 'Dissolved oxygen is consumed', 'All nutrients disappear instantly', 'Salt becomes pure water', 'Oxygen never changes'],
            ['Why may fish die during severe eutrophication?', 'Dissolved oxygen can become too low', 'Water always freezes', 'Water becomes pure nitrogen', 'Fish stop needing oxygen'],
            ['Which practice helps reduce fertiliser runoff?', 'Applying appropriate amounts of fertiliser', 'Applying excessive fertiliser before rain', 'Discharging sewage into rivers', 'Removing all riverbank vegetation'],
            ['Which action can reduce nutrient pollution?', 'Treating sewage before discharge', 'Adding fertiliser directly to ponds', 'Dumping manure into rivers', 'Discharging untreated sewage'],
            ['What is a source of water pollution?', 'Untreated industrial wastewater', 'Clean collected rainwater', 'A sealed clean water bottle', 'Filtered drinking water'],
            ['Which gas is commonly produced when sulfur-containing fuels burn?', 'Sulfur dioxide', 'Helium', 'Argon', 'Neon'],
            ['Which gas can contribute to acid rain?', 'Sulfur dioxide', 'Oxygen', 'Helium', 'Argon'],
            ['Which action reduces air pollutants from unnecessary car use?', 'Walking for suitable short journeys', 'Leaving engines idling', 'Driving more empty cars', 'Burning waste beside roads'],
            ['Which property makes carbon monoxide dangerous to humans?', 'It interferes with oxygen transport in blood', 'It has a bright warning colour', 'It supplies extra oxygen to blood', 'It is a harmless noble gas'],
        ];
    }
}
