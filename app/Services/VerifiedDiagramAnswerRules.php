<?php

namespace App\Services;

/** Reviewed area diagrams, bound to both the printed prompt and the image digest. */
class VerifiedDiagramAnswerRules
{
    public const VERSION = 'reviewed-diagrams-v1';

    private const NUMBER_LINES = [
        '6275ac42c977dd7a2dc573161b65d4d0f512e4fb0621c088aca87c378e85e4b0' => '-4 < x ≤ 4',
        'cba37aa8c485e6981c7dfdf728c6afcfa9a1a97c3320a014d90655219e02fd68' => 'x ≤ 1',
        'b909b4f7db0c98418d266728f1446d2a1f2f51abd626fcc651c76cd219f28f3a' => 'x ≥ -3',
        '6f5b14e1758fc54df77340035947e61b5b2b86674ce45d71b8fa5109ca66ba7b' => '-2 ≤ x ≤ 3',
        '33a1646a948e264350ac7a2d6d9df3116275a10dee92030436f1817f1859f91d' => '108 ≤ x < 114',
        'd7cfa5802cd7298efad140549a861350039ecf35ed0a4d6f5216112b860a804b' => '-4 < x < 4',
    ];

    private const FREQUENCY_TABLES = [
        'f8bf72739945407519fcc2b96091461272cc0acef4eb518d173548d672c2fb47' => [5, [3, 8, 10, 6, 4, 2]],
        '0eada055a84a8eeeb1ad5026d09629f8c989ee2bfc9eb3fd8671e548e7ca161d' => [1, [10, 7, 5, 12, 8, 2]],
        'a304ad474bf54d7b7ec4eb2dd5bba94a541eab0b83ffda2fa495551d8ca71aab' => [5, [2, 3, 6, 1, 3, 4]],
        '20a4aee7a272f69c97fe9a1664829270f2ad81854f21ae93fdda115fa629fad4' => [0, [2, 7, 9, 12, 1, 3]],
        '476dcc05c02754e19036f407a6d3f5f6cfad72b95c27cba097fe37b34533d512' => [0, [20, 30, 25, 18, 5, 2]],
    ];

    // Operands are read from the reviewed image, in the order required by each rule.
    private const TRIANGLES = [
        '8872d52dd56999ebf37358e7ee8380b9e820bf5d5c6408a0d498e4f279fba83a' => ['cosine_length', [4.8, 5.9, 61], 'm'],
        '22f68f1984d98c7ad75baa78578aa6ec93ade54239ddff088f8201f8d4351bcc' => ['sine_length', [5.9, 105, 52], 'm'],
        '5c1f4879d00e0589e9b20d10f63e326001dfb889175092de61e983cbe8283ded' => ['cosine_length', [11, 17, 110], 'cm'],
        '948fb8dbceef2fe262c654b9489b88b9dff28638c57709c3643eb45db2302299' => ['cosine_length', [16, 20, 54], 'cm'],
        '0aefb44cb583390f9b7ba9255cebbc915b220947d38006c4c28497a363752751' => ['cosine_length', [5, 8.75, 42], 'cm'],
        'a0eaa432f4a786f417a8c4e93696d5aee4008467aae4543c2173c7bfb8a1daa9' => ['given_product', [17, 0.309], 'm', 'Find the unknown marked length.'],
        '9ff838745afde550e865317d70dd8c9413152a0d982ea6e6d5e71676ad0b3df7' => ['given_product', [15, 0.707], 'cm', 'Find the unknown marked length.'],
        '04352d801ff413632cf58f3792e2693d068bf8e91a93012a11d80f2d6c9a8629' => ['given_product', [20, 0.951], 'm', 'Find the value of the length X in each of the following questions.'],
        'bed818712b700e207ebe5f828b01b6fc5c3fa60d213d25fae10807d68b5ceb5d' => ['cosine_angle', [6, 11, 8.5], '°'],
        'bd0166d518a5984b8918fa2e503eadfaafa7fee0bfe27f8ce3d4125c4ffff68d' => ['cosine_angle', [5, 9, 7.6], '°'],
        'a6f28e1403bf5b9e0ff09cae12a375720f7e4805cdd3c132c5f05bf1837d82a0' => ['given_quotient', [48, 0.6], 'cm', 'Find the value of the length X in each of the following questions.'],
        '662dd03cdb8620b1075e032f13e7373f89b2e0efcdb59ca43d20c03ff191188b' => ['cosine_angle', [4.3, 5.6, 5.8], '°'],
        '79c1d315b26f594cc1788e87cc8d5251da6ea4f12c96770648f4594cb1320d2e' => ['given_product', [18, 0.5], 'cm', 'Find the value of the length X in each of the following questions.'],
        '94a1de9e470e89f8bff5f85beab0a4b1b6eeab0b0e9f694c9758fb2023b3af7c' => ['cosine_angle', [15, 17, 10.2], '°'],
        '34ceefc9491462598d0bdefda6ed4b4abab02175d18f29f3d2751c9707e0b8c9' => ['sine_angle', [14.1, 123, 6.9], '°'],
        '4c80c73db1adf7d6b1420589fb4f75e8ebc6688dfbff0e9dff283322b2544bba' => ['sine_length', [13, 18, 123], 'cm'],
        'b5e05fdbce9b9ef04d516df2b8a8d4fca06b187580f5b6a7d9533a5060d08479' => ['cosine_angle', [9, 10, 6], '°'],
        '7b976f4f371d7ec6960abae0762f497d6ef5e80c189590092d759bef6d4b7fd2' => ['sine_length', [15, 35, 50], 'cm'],
        '8d33e74ea9a8ff15c8b4ed455b94d4c502df7f8a09bf3c8e81f1b16b7b967882' => ['sine_length', [6, 15.3, 42], 'mm'],
        '2636d063185c410dd2b7708e274f1ed1550671a4ce9c9fcb6a926fbdfd2d7c8a' => ['cosine_length', [6, 9, 44], 'mm'],
        'bf77a444515fde65ae749d77ae42511c53faeaaebe39ec3b86c7c8b5785d8069' => ['tangent_angle', [12, 2500], '°', 'Find the value of the marked angle. Use a calculator.', 'Answer the attached question. Use the units printed in the diagram.'],
        '0f5019ced25a86ab172d8c5690a2dd075e150cd6715a9e37526a77eac45b369b' => ['tangent_angle', [8, 13], '°', 'Find the value of the marked angle. Use a calculator.'],
        '15c9349b814453dc42eab24da0ece69f0cd011de9878c2a01245f8260731fbaf' => ['given_value', [56.44, 1], '°', 'Find the value of the marked angle.'],
        'e87e085c61ff21f10d8a66b1cb979283d2b53d1cd737a93724545cff4b5d5b0d' => ['sine_length', [6, 15.3, 42], 'mm', 'Find the unknown marked length:', 'Diagram:', 'x'],
        '019e93358972f9b1cdd85fb77134222232efdb7dd0fa1c72f60d7f2718d3364d' => ['sine_angle', [14.1, 123, 6.9], '°', 'Find the unknown marked angle:', 'Diagram:', 'x'],
        '9bf1358bd312723662805a912494960a0d3ad73fc4fe3a685392942b8e47bf15' => ['cosine_angle', [6, 11, 8.5], '°', 'Find the unknown marked angle:', 'Diagram:', 'x'],
        '0c327ef20d0cb4b86084b830b5459ccde33297a9e9da978121fb44cddce9f94a' => ['cosine_angle', [4.3, 5.6, 5.8], '°', 'Find the unknown marked angle:', 'Diagram:', 'θ'],
        '2e2f030efe79e28df92c27677085215bbbfef778a137f57a440b2b61aba08616' => ['sine_length', [13, 18, 123], 'cm', 'Find the unknown marked length:', 'Diagram:', 'y'],
        'f54514858139e641d5592a74b6c2d644b4730884be00ffd6c98543287a16f186' => ['cosine_length', [11, 17, 110], 'cm', 'Find the unknown marked length:', 'Diagram:', 'y'],
        'bb411d8845c04df357bde1565ffa74c7a95ebefa5861b0e6c05c20e182aafb2b' => ['cosine_length', [4.8, 5.9, 61], 'm', 'Find the unknown marked length:', 'Diagram:', 'x'],
        'c7b63f62284ca3bfe9ca765ed78be3473b1fd8dc0da4d7011ff23600d564c942' => ['cosine_angle', [15, 17, 10.2], '°', 'Find the unknown marked angle:', 'Diagram:', 'x'],
        '6925d341c64616f2452e58da140afac982f1e8d7a5b2b830c36b05411c84c8af' => ['cosine_length', [6, 9, 44], 'mm', 'Find the unknown marked length:', 'Diagram:', 'x'],
        'fcefc4d09af6f34d1459b6720f8792941852935a7ae3fb5c27ad08ea4d8bd4a3' => ['sine_length', [5.9, 105, 52], 'm', 'Find the unknown marked length:', 'Diagram:', 'x'],
        'eeb44581433a21d1d340080fe34bdaea0c218946c1516eb423565d6e87d5a58f' => ['cosine_length', [5, 8.75, 42], 'cm', 'Find the unknown marked length:', 'Diagram:', 'y'],
        '14901e18ce0d88e9476e379319e2762be546ef714901502ef7395c21d3fc2eb1' => ['cosine_angle', [5, 9, 7.6], '°', 'Find the unknown marked angle:', 'Diagram:', 'x'],
        'f208b780b9931b907ead89adfe1a26997ff110599a02061dfd8b1afa47de4503' => ['cosine_length', [16, 20, 54], 'cm', 'Find the unknown marked length:', 'Find the unknown marked length:', 'x'],
        'e0a40de25f302a94f2394a3165449d00ec31697496fd722740bbfbe9d1bc4fc3' => ['sine_length', [15, 35, 50], 'cm', 'Find the unknown marked length:', 'Diagram:', 'x'],
    ];

    // Each text transcription was checked against the stored image before solving it.
    private const ALGEBRA = [
        '2782b363b5b49f9c161884e93598d2dfa5e0475452102961f96d00e5b2638cf2' => ['Make x the subject of the formula.', 'ax+b=d(2+e)', '', 'Answer the attached question.', 'Multiply both sides by 2+e, which must be nonzero.'],
        '3a03cb54390be9fe4721cb2c04e533382fee428fd7f869828d4c021896ad191b' => ['Solve the cubic equation.', 'x^3-x^2-4x+4=0'],
        'f03a69a47c9644c9c0a0da031e1ff7af6282c0b0470047b179d639f541df3a37' => ['Simplify.', '√18', 'Simplify:', 'Simplify the expression shown.'],
        '5a31df1d74676bcf806616211442e1c5fc8b6fbaaebf34f5d26750a5f294cb6a' => ['Simplify.', '4/√2', 'Simplify:', 'Simplify the expression shown.'],
        '0a492d6a70252f2582fd2b697d9b13fd4c6853272cbddf54a0acef18a1f265d9' => ['Simplify.', '21/√7', 'Simplify:', 'Simplify the expression shown.'],
        'df962167f7cfa36904f579da3ef9964c35d136eaf08547eac054a6ae41cee0a4' => ['Simplify.', '√8×√6', 'Simplify:', 'Simplify the expression shown.'],
        '3982865d14036e51efdfb77381150a005799e6647a82ee3138b98b41ccbe0267' => ['Simplify.', '4/(√2+1)', 'Simplify:', 'Simplify the expression shown.'],
        'a37cb6270d830eaf36dce785a7aad80f4fa806d8764de0bc9821287e9ebbb7b7' => ['Solve the following equations:', 'k^2-256=0', '', 'Answer the attached question.', 'Substitute y=3x+k into x²+xy+16=0. Tangency requires the discriminant of 4x²+kx+16 to be zero.'],
        'd76fc550a2c678225df597b09e0a5e25304399de34fa3686d850bfed4a16d9da' => ['Solve the cubic equation.', '4x^3-7x^2-21x+18=0'],
        '971d7df304123fd788be363cba3d80efe418bbfd1202ebf73613a0e8074c1257' => ['Factorise the following', '2x^3-11x^2-20x-7'],
        '48652609ac1a2799da0e420abdc655468a1b29aca9321372c34729a29a5a9814' => ['Solve the inequality.', '9k^2-16k<0', '', 'Answer the attached question.', 'Rearrange to x²+(2−3k)x+k+1=0. No real roots requires its discriminant 9k²−16k to be negative.'],
        '997ed67e5c1a553b7000161b1770f96a1b660dadcd95a867ec808e8163e1dc6e' => ['Solve the cubic equation.', '2x^3+3x^2-11x-6=0'],
        '137200f5d2fd32c9096ae23dfc85bd5c8ad1f95a01cc4df94a1b345784e16af9' => ['Make x the subject of the formula.', '1-yx=2(3+t)', '', 'Answer the attached question.', 'Multiply both sides by 3+t, which must be nonzero.'],
        '67fcbdaa546d8a5109dab9e13fc7055eff999dce58f1b542413e9b4985a48b94' => ['Simplify.', '4+√20', '', 'Answer the attached question.', 'Substitution gives x²+(4−k)x+5=0. Tangency requires (4−k)²=20. Only 4+√20 is positive.'],
        'b954d08cb6c5340902bb5a3ed915b842a7437d748cce631dab50754cf3362e6d' => ['Make x the subject of the formula.', '2+e=d(ax+b)', '', 'Answer the attached question.', 'Multiply by ax+b, retaining the restriction that this denominator is nonzero.'],
        '25fa39023d6c575e8319899304c2578e315a0f81b24598554bdc554c9b2c6b8a' => ['Write down the conjugate of the expression in part (a) only.', '3+√2', 'Write down the conjugate of the expression in part (a) only.', '3 + √2'],
        '933f75f9d905f5d5b4b0ff22b869be0e20aa09915f825daf86d861fe0db382c7' => ['Write down the conjugate of the expression in part (e) only.', '9+2√6', 'Write down the conjugate of the expression in part (e) only.', '9 + 2√6'],
        'e5fb35cb89439d1024a3c94cedad64db8f78f7febd1829b09405d1d6e95c6515' => ['Write down the conjugate of the expression in part (d) only.', '1-3√2', 'Write down the conjugate of the expression in part (d) only.', '1 − 3√2'],
        'caf2ffd757fd8bbc9228953ebef370fac8785ff2da16e89eb35e7102f2b282db' => ['Write down the conjugate of the expression in part (b) only.', '2-√5', 'Write down the conjugate of the expression in part (b) only.', '2 − √5'],
        '5aebebc4801029d91d41eac738015b81f98966ed39c8a4f22c79a037390fc43a' => ['Write down the conjugate of the expression in part (c) only.', '5+√7', 'Write down the conjugate of the expression in part (c) only.', '5 + √7'],
        '6aefd4c68fe0d49c72d54141dcc9e57cace79eb75810916b668ba601e87044ae' => ['Solve the cubic equation.', '3x^3-10x^2+9x-2=0'],
        '9ab5edd1a42168b86f69b5bda0462ce4a685cc3b66d913ab43f6b37c3ce29413' => ['Make x the subject of the formula.', '1+2t=2t(px+b)', '', 'Answer the attached question.', 'Multiply by px+b, retaining the restriction that this denominator is nonzero.'],
        '7a4c7610f3826ccd059217d453075700fdc2b4adae4226067f934e9ac8c290d8' => ['Make x the subject of the formula.', '3-ax=t(2+x)', '', 'Answer the attached question.', 'Multiply by 2+x, retaining the restriction that this denominator is nonzero.'],
        '2ccb8903657308a240f67a1739481564be7db364abc5cdc5e577f2db07752ec2' => ['Solve the inequality.', '32k≥0', '', 'Answer the attached question.', 'Substitute y=kx−2 to give (k²+1)x²−4(k+1)x+4=0. Intersections exist when its discriminant 32k is nonnegative.'],
        '9e800e3f644edb6ad8d24fe1abc9227f1556ea2b846e7cfc724a8f3d662b6545' => ['Solve the simultaneous equations:', "x+4=6\n2y+3=9", 'Practice Questions', 'Answer the attached question.', 'The scale factor from ABC to APQ is 3/2. Therefore AC=4 gives AQ=6, and AP=(3/2)AB so y+1.5=1.5y.'],
        'e62083e82f5f8bb848c972d225db0db00d2fff149c25cb50e86778bbbd9170d5' => ['Simplify and evaluate where possible.', 'x^-7', 'Simplify and evaluate where possible.', 'Answer the attached question.'],
        '17149f0731d831323158c8fd8ed3b6f569b3587dcc96d8a9389db1b391ca52a1' => ['Solve for x.', '(ln x)^2=4', 'Solve for x.'],
        '4100e7c632fdcb1111cffb035da62aef8f241800062ae92366801a987ec0ed06' => ['Solve for x.', 'ln x=lg 3', 'Solve for x.'],
        '0a2de31b7ab234c69f1feaba93c4727dfe86d7bc078eeda03b23bfc6b75e1948' => ['Solve for x.', 'lg 3x=9', 'Solve for x.'],
        '8cbdf06bf20f3f2ee47f79114e983e648975caac7858c4d6f14ace2efd046b95' => ['Solve for x.', 'lg x=0.61', 'Solve for x.'],
        'dafe41ecde849779bfa0d7380224441a1c1b3266172c2c9085b6834244c2cd60' => ['Solve for x.', 'ln 2*ln 4x=3', 'Solve for x.'],
    ];

    private const COMPLETED_SQUARES = [
        '86265a39bdafc5229019d178a559e6958ec9c431fb6c814097d34ccee956bc57' => '2x²+6x−10',
        '6d7b2173a5aefbcffe7dc130273e612d1f1100f1f72bf7927a8b71330dd2240a' => '3x²+9x+15',
        '8d7c11a89996ede3cc821743421d2a4eec581f1a533f1e232ed39c309b5d5fd8' => 'x²+3x+12',
        '460527e4ae6ec994044b1c85f6201859e03aeb0e02216731d32fb15eb2704848' => 'x²+2x+6',
        '3d4896457e0dab125ea766c400c1fb28b93009a1d80e913fdbeca75362e0aac6' => '2x²+5x−4',
    ];

    private const MEASUREMENTS = [
        'ec55ce262b6b808dda1bb73c1f7d3209a4729de5c56040650588554c5bdbd387' => ['', 'Answer the attached question.', '3*(8/2)*(8/2)*(8/2)', 'cm³'],
        '5e0da78e60d5064e44cd569afce9e822bd8761f1f43be53f7068d19dd08c95c4' => ['Calculations Using Diameter', 'Find the area of a circle with a diameter of 14 m. Use π = 22/7.', '7*7*22/7', 'm²'],
        'e28d734215a46058eff595c7722095f0fde2235fa6f1a88127bfc73889642f82' => ['Identifying the Correct Base and Height', "A triangle has side lengths of 6 cm, 8 cm, and 10 cm. If the height corresponding to the 10 cm base is\n4.8 cm, calculate its area.", '10*4.8/2', 'cm²'],
        'd6d68074e58b47b97a8b8f814ba1e3cf35f5e6ccb6508153b17cbfbdf44825ab' => ['Finding Missing Sides (Working Backward)', 'The area of a square is 64 cm². What is the length of one of its sides?', '8', 'cm'],
        '3772c5d2a7a505ee4041755c8dc9de1946fd94ad133b6c47658928dfff079508' => ['Identifying the Correct Base and Height', 'An obtuse triangle has a base of 9 m and an exterior perpendicular height of 6 m. What is its area?', '9*6/2', 'm²'],
        '31cdee144fcd7e49b7c063ded0fc48d5cdaa1186388769fce91e0bb433e4211e' => ['Practice Questions', 'Answer the attached question.', '18*5/25', 'cm'],
        'd979f148d5232b3f1b41700e4f85e290632f46a7e7da3e5d8da4d3391f388787' => ['Practice Questions', 'Answer the attached question.', '4*9/6', 'm'],
        '3477c987c4395a4f613e670cdf3274dabd2695d451d91a1e509d1316bba63e65' => ['Practice Questions', 'Answer the attached question.', '10*2.8/14', 'mm'],
        'e583ed840d5e25470f08194ad5f5b2b539539713f752af736a384d322c650290' => ['Practice Questions', 'Answer the attached question.', '5*20/3', 'cm', 'approximate_numeric'],
        '169ceed3e58d858260d94050785ce03554750df347319867cf081f7e53c2afa0' => ['Word Problems & Composite Shapes', "A trapezoidal garden has parallel sides of 14 m and 22 m, with a perpendicular distance of 10 m\nbetween them. If turf costs Rs 150 per m², find the total cost to cover the garden.", '(14+22)*10/2*150', 'Rs'],
    ];

    private const ANGLES = [
        '924c60ec6645b390281a8af688522d36af98110697ecee0059ac3cb7466ec1bd' => ['Isosceles Triangle', ['x' => '180-40', 'y' => '(180-40)/2', 'z' => '(180-(180-40))/2']],
        '7cb0415674c46baa398a99dda4b8cd6944e157182f6d73170bf411ca14df4338' => ['Isosceles Triangle', ['x' => '2*50', 'y' => '180-50-25-40-40']],
        'a826d7781442ff1707cf2b6647a217bfee0ff3d2331ba491d6bb056adabc0ea4' => ['Isosceles Triangle', ['x' => '(180-90)/2', 'y' => '180-45-30-45-45']],
        '8e155cf59ca4d4ece94de2a7ec55afe8d80a0d2be9de2fb97526a9aca9abd227' => ['Angles in the same segment are equal', ['x' => '50', 'y' => '180-90-50']],
        'a265a91397b4590296c97db0ded06fe88365f3d2e00d942deb72aa688da9cc30' => ['Isosceles Triangle', ['x' => '(180-(360-250))/2']],
    ];

    private const AREAS = [
        '667d8ab159f6ea3eb8d492ed50f1c7912c1fcf7b7033e7cc954823739abe251d' => ['Calculate the area of a rectangle with a length of 14 m and a width of 6 m.', '14*6', 'm²'],
        'c0c0a5649c770319aab0165c832483920a40ef23e263536bf3d2b6bb159c1b38' => ['Find the area of a triangle with a base of 10 cm and a height of 6 cm.', '10*6/2', 'cm²'],
        'f5f57475448d2ef6acc9ae80e06f317129a60c463330a6664297998836cb445d' => ['Find the area of a square with a side length of 9 cm', '9*9', 'cm²'],
        'f1457d55d1308cbbdf0f475432130da562af61ac8e5a67bd3df42ca3e46af12f' => ['Find the area of a triangle with a base of 7.5 cm and a height of 4.2 cm..', '7.5*4.2/2', 'cm²'],
        '5889ad7c84b0d8ae112950a0260da7e9cea06ffbd963cd94b2d989eb0c79e798' => ['Calculate the area of a triangle with a base of 15 m and a perpendicular height of 8 m.', '15*8/2', 'm²'],
        '77ea5353cc8d03801225c3e2fade55dd1596d667f6f16cb638c7dfc8caa3a1a4' => ['Find the area of a trapezium with parallel sides of 8 cm and 12 cm, and a perpendicular height of 5 cm.', '(8+12)*5/2', 'cm²'],
        'aad54562ab7d9ccf63c58cc4652e2b38895e48d373c7bc47975530252d777014' => ['Find the area of a circle with a radius of 7 cm. Use π = 22/7.', '7*7*22/7', 'cm²'],
        '95cbae57ec5e9ad3483a910d3f3ec92e68303aaf6a97f4e5bddb6a0c336a2f75' => ['A circular coaster has a radius of 4.5 cm. Calculate its area to 1 decimal place.(π = 3.14)', '4.5*4.5*3.14', 'cm²', 1],
        '964460ed4533898ce020106eb6569e51c5fbcd955e380e0e6c4891e72ac65a28' => ['Calculate the area of a circle with a radius of 5 m. (Use π = 3.14)', '5*5*3.14', 'm²'],
        '5eee52e461ee1f07cc9643fc2e30c4534eb54c60c6799c3bc945da3b1d17c38b' => ['Find the area of a rectangular garden measuring 12.5 m by 8.4 m.', '12.5*8.4', 'm²'],
        'b7c4d8f922b9ea7f5718517e5337962266fa6d54ca59a092755e2d483bc595a7' => ['Find the area of a sector with a central angle of 60° and a radius of 7 cm. Use π = 22/7.', '60*7*7*22/7/360', 'cm²', 'significant'],
        '59f774a25419996e4ec7b3e4c5fcb0c42b208db518585742ea90e0cf8b450066' => ['A square tile measures 2.5 cm on each side. What is its area?', '2.5*2.5', 'cm²'],
        '1fdbb6763df38883c2b8d4ea355485fd1d11f55623631e613825f5febcf3ad36' => ['Find the area of a sector with a radius of 14 cm and a central angle of 45°. Use π = 22/7.', '45*14*14*22/7/360', 'cm²'],
        '3b174d58d8d14884800eb9d159ac531f788fe148886383cfeeb7bdd330e0894b' => ['A trapezium has parallel sides of 7.5 cm and 10.5 cm, and a height of 4.2 cm. Find its area.', '(7.5+10.5)*4.2/2', 'cm²'],
        'aefab627adac9cdade232deb6510fc562052b6c02648f0a3be6240443ab64a6b' => ["A right-angled trapezium has parallel sides of 14 cm and 20 cm. The side perpendicular to both parallel\nsides measures 8 cm, and the slanted side measures 10 cm. Calculate its area.", '(14+20)*8/2', 'cm²'],
    ];

    public function __construct(private ExactMathAnswerService $maths) {}

    public function suggest(array $content): ?array
    {
        if (($content['instructions'] ?? '') === 'Consider the following diagrams:'
            && ($content['text'] ?? '') === "(a)How many cubes can fit inside the cuboid?\n(b)How many cubes can fit inside the cuboid?"
            && array_column($content['diagrams'] ?? [], 'sha256') === ['f162ccf29417f0ce2986637c7f4293091b76f9b1a474552d76bba8bdc129b514', '96115ccc1031fb1a5e2d421bf2507be7e6b122df280195a58da6770e1411dced']) {
            $first = intdiv(12, 3) * intdiv(6, 3) * intdiv(5, 3);
            $second = intdiv(14, 5) * intdiv(5, 5) * intdiv(3, 5);
            $answer = '(a) '.$first.'; (b) '.$second;
            return ['supported' => true, 'generator' => self::VERSION, 'answer' => [
                'final_answer' => $answer, 'accepted_answers' => [$answer], 'working' => ['Count complete cubes along each dimension and multiply. The second cuboid has depth 3, smaller than the cube side of 5.'],
                'marks' => null, 'marking_method' => 'exact_symbolic', 'answer_form' => 'labelled_counts', 'unit' => null, 'rubric' => [],
            ]];
        }
        if (!empty($content['math']) || count($content['diagrams'] ?? []) !== 1) return null;
        $diagram = $content['diagrams'][0];
        $hash = $diagram['sha256'] ?? '';
        if ($multipart = (new MultipartAnswerRules($this->maths))->suggestDiagram($hash, $content)) return $multipart;
        if ($remaining = (new RemainingWorksheetAnswerRules($this->maths))->suggestDiagram($hash, $content)) return $remaining;
        if ($trialBalance = (new TrialBalanceAnswerRules())->suggest($hash, $content)) return $trialBalance;
        if ($statement = (new FinancialStatementAnswerRules())->suggest($hash, $content)) return $statement;
        if ($cashAccount = (new CashAccountAnswerRules())->suggest($hash, $content)) return $cashAccount;
        if ($cashBook = (new ThreeColumnCashBookRules())->suggest($hash, $content)) return $cashBook;
        if ($proof = (new VerifiedProofAnswerRules())->suggest($hash, $content)) return $proof;
        if ($progressionProof = (new ProgressionProofRules())->suggest($content, $hash)) return $progressionProof;
        if ($graphSketch = (new GraphSketchAnswerRules())->suggest($content)) return $graphSketch;
        if (($content['instructions'] ?? '') === '' && ($content['text'] ?? '') === 'Use the attached table to answer the question.') {
            $table = match ($hash) {
                'd0be2e8c1f43943e84022ceba4c1a00137374d19af70cfe06bd08062afaacd75' => [[0,10,20,30,40,50,60], [4,12,14,22,18,10], 'm', 'marks', true],
                '9da398a8f9ce79ede6f3afd5235f297ea2b7ac76d2d8b3402c31a706d65b6b70' => [[0,20,40,60,80], [5,20,10,5], 'n', 'lengths', true],
                '83393a3b3ded1a4ef65583154af7b93804bc8e54890edc5c7499e8f6e805f897' => [[0,10,30,60,100,120], [4,20,39,32,6], 't', 'minutes', false],
                'b68f4fde692e6fd9a4b8f9b5a3a3f290baedff36d273994420901e619008e30b' => [[0,4,8,12,16,20], [4,8,7,4,2], 't', 'minutes', true],
                default => null,
            };
            if ($table !== null) {
                $result = (new StructuredNumericAnswerRules($this->maths))->groupedSummary(...$table);
                $result['generator'] = self::VERSION;
                return $result;
            }
        }
        $curve = match ($hash) {
            '65fc537db9db9bcd4b8e22c3dc8318a1e6f5cad73c5e73db66868a0c1b897539' => ['The diagram shows y=a cos(bx)+c. Find a, b and c.', 2, -6, 3, 8, 'cosine'],
            'a556d9a5c336cdcf2223541937dbd217637afe22de6bf0f729d66116e6ce60e0' => ['The diagram shows y=a sin(bx)+c for -360°≤x≤360°. Find a, b and c.', -1, -7, 2, 3, 'sine'],
            'a04440b17f1ad0cf6a3a5c6e4c458c570d1e83c49f373a92b164e0a3f055d64a' => ['The graph of y=a sin(bx)+c is shown for -180°≤x≤180°, where a, b and c are integers. Find a, b and c.', 2, -8, 4, 1, 'sine'],
            '56471d9d1e7d10c5b8e9025693f7723640369c644f5aeeda9a6ccafc91da11fb' => ['The diagram shows y=a sin(bx)+c where a, b and c are integers. Find a, b and c.', -2, -6, 3, 1, 'sine'],
            default => null,
        };
        if ($curve !== null && ($content['instructions'] ?? '') === '' && ($content['text'] ?? '') === $curve[0]) {
            [, $max, $min, $bNumerator, $bDenominator, $function] = $curve;
            $amplitude = ($max-$min)/2; $midline = ($max+$min)/2;
            $b = $bDenominator === 1 ? (string) $bNumerator : $bNumerator.'/'.$bDenominator;
            $answer = 'a='.$amplitude.', b='.$b.', c='.$midline;
            return ['supported' => true, 'generator' => self::VERSION, 'answer' => [
                'final_answer' => $answer, 'accepted_answers' => [$answer], 'working' => ['The maximum and minimum give amplitude '.$amplitude.' and midline '.$midline.'. The period of the plotted curve gives b='.$b.'.'],
                'marks' => null, 'marking_method' => 'exact_symbolic', 'answer_form' => $function.'_parameters', 'unit' => null, 'rubric' => [],
            ]];
        }
        if (($content['instructions'] ?? '') === 'Solve the equation for all angles x in the interval 0° < x < 360°.'
            && ($content['text'] ?? '') === 'Answer the attached question.') {
            $equation = match ($hash) {
                '7911702c1659b9232ae9343c29f6d6537131aebf8139a8c563f41333da5353b3' => ['cos', 3/10],
                'f27c964513f619cddec496b90aafaf8229bfb11233583f6e362177abf9c0a730' => ['tan', 1.732],
                '66e748526d7173c1e1305bbef240c8f637ca117c7792aced2777ac46b11bfcf5' => ['sin', 0.866],
                '2e3c1a834be2c0456e2016eefade8e2af09940a46417b514c6f82fc0faae23d4' => ['tan', -2],
                'a359f66a42a4bfe26f4312991d8e1ecac8d54f88d97e2cd267cee94d4faa21ab' => ['cos', -0.71],
                default => null,
            };
            if ($equation !== null) {
                [$function, $value] = $equation;
                $principal = rad2deg(match ($function) { 'cos' => acos($value), 'sin' => asin($value), 'tan' => atan($value) });
                $angles = match ($function) { 'cos' => [$principal, 360-$principal], 'sin' => [$principal, 180-$principal], 'tan' => [$principal, $principal+180] };
                $angles = array_map(fn ($angle) => $angle < 0 ? $angle+360 : $angle, $angles);
                sort($angles);
                $answer = implode(' or ', array_map(fn ($angle) => 'x='.number_format($angle, 1, '.', '').'°', $angles));
                return ['supported' => true, 'generator' => self::VERSION, 'answer' => [
                    'final_answer' => $answer, 'accepted_answers' => [$answer], 'working' => ['Solve '.$function.' x = '.$value.' using the inverse function and find both solutions in the specified interval.'],
                    'marks' => null, 'marking_method' => 'exact_symbolic', 'answer_form' => 'rounded_angle_values', 'unit' => null, 'rubric' => [],
                ]];
            }
        }
        if ($hash === '0ef2c9e70fe7da163c752aca532c4fdd66ef4a93df7efd8d26a3990951965b61'
            && ($content['instructions'] ?? '') === '' && ($content['text'] ?? '') === 'Which row correctly describes the characteristics of a vein?') {
            $answer = 'B. Thin wall, wide lumen, low blood pressure.';
            return ['supported' => true, 'generator' => self::VERSION, 'answer' => [
                'final_answer' => $answer, 'accepted_answers' => [$answer], 'working' => ['Veins have relatively thin walls and wide lumens, and carry blood at low pressure. Row B lists these features.'],
                'marks' => null, 'marking_method' => 'exact_symbolic', 'answer_form' => 'multiple_choice', 'unit' => null, 'rubric' => [],
            ]];
        }
        if (($content['instructions'] ?? '') === '' && ($content['text'] ?? '') === 'Answer the attached question.') {
            $function = match ($hash) {
                '8d1b59467b99b0d075a36fcf20cb0c2b05deed15fe1df01d9ec5d09ad85e121f' => ['(a) f^-1(x)=(12-x)/4; (b) x=10/9', 'Solve y=4(3−x) for x; for g(x)=6, solve 5(3x−2)=6x.'],
                '1f39a4ecf6c451aa4bdfdab92a98f1b0dfa9d2007d159cd81354a3a528164be4' => ['(a) '.(5-4*(-3)).'; (b) f^-1(x)=(5-x)/4', 'Substitute −3 into f(x)=5−4x and solve y=5−4x for x.'],
                '5579fc226eb0fec6f54bc840406d92cfce154b3ee17355aa80e92f63787f01fb' => ['(a) '.((6*3+2)/5).'; (b) f^-1(x)=(5x-2)/6; (c) '.((5*4-2)/6), 'Use f(x)=(6x+2)/5, then rearrange to find the inverse and substitute 4.'],
                'd7721fd91b651c420b921214c53c0118595879d5ee59b1d1faa78d64f951e394' => ['(i) '.(-5-3).'; (ii) m='.(3-4).' or m='.(3+4), 'Evaluate f(−5)=−5−3 and solve (m−3)²+1=17.'],
                'd0ea7514eed953b09a5571b5290fafdecc50a61dc032929ef3db2d3e2c90aba3' => ['f^-1(x)=(x+7)/3', 'Solve y=3x−7 for x.'],
                default => null,
            };
            if ($function !== null) {
                return ['supported' => true, 'generator' => self::VERSION, 'answer' => [
                    'final_answer' => $function[0], 'accepted_answers' => [$function[0]], 'working' => [$function[1]], 'marks' => null,
                    'marking_method' => 'exact_symbolic', 'answer_form' => str_starts_with($function[0], '(') ? 'function_parts' : 'inverse_function', 'unit' => null, 'rubric' => [],
                ]];
            }
        }
        if ($hash === '4d633d07a16f945dc904f0066567ee7bbf584aa7ee5c6b1099b9df4f542afe23'
            && ($content['instructions'] ?? '') === ''
            && ($content['text'] ?? '') === "(a) The diagram shows a prism ABCDEF. ∠ABC = ∠EFD = 90°, AB = 12 cm and BC = 9 cm. The volume of the prism is 756 cm³. Calculate the length of the prism.\n(b) A solid metal cylinder has radius 15 cm and height 50 cm. Calculate the total surface area of the cylinder. Use π = 3.14.") {
            $length = 756 / (12 * 9 / 2);
            $surface = 2 * 3.14 * 15 * (15 + 50);
            $answer = '(a) '.$length.' cm; (b) '.number_format($surface, 0, '.', '').' cm²';
            return ['supported' => true, 'generator' => self::VERSION, 'answer' => [
                'final_answer' => $answer, 'accepted_answers' => [$answer], 'working' => ['Divide the prism volume by the area of its right-triangle cross-section. For the cylinder, use 2πr(r+h) with π=3.14.'],
                'marks' => null, 'marking_method' => 'exact_symbolic', 'answer_form' => 'labelled_quantities', 'unit' => null, 'rubric' => [],
            ]];
        }
        if ($hash === '89801c761d513548d0dad7d3b023ebfa88fd7c2818f4f786f40de53c89e1503b'
            && ($content['instructions'] ?? '') === '' && ($content['text'] ?? '') === 'Answer the attached question.') {
            $km = 18 * 15 / 10;
            $kn = $km - 18 * 10 / 15;
            $answer = 'KM='.$km.' cm; KN='.$kn.' cm';
            return ['supported' => true, 'generator' => self::VERSION, 'answer' => [
                'final_answer' => $answer, 'accepted_answers' => [$answer], 'working' => ['The scale factor is KL/LN=15/10. Use LM=18 to find KM=27 and NM=12, then subtract NM from KM.'],
                'marks' => null, 'marking_method' => 'exact_symbolic', 'answer_form' => 'exact_measurement_pair', 'unit' => null, 'rubric' => [],
            ]];
        }
        if ($hash === 'fcda3461e3fd2ee6ac0de49ebb1b00733104cbe821d46325db3562d7b4aa256f'
            && ($content['instructions'] ?? '') === '' && ($content['text'] ?? '') === 'Answer the attached question.') {
            $numerator = 4 ** 2; $denominator = (4 + 6) ** 2;
            $gcd = BoundedPolynomial::gcd($numerator, $denominator);
            $answer = '(i) '.intdiv($numerator, $gcd).':'.intdiv($denominator, $gcd).'; (ii) '.intdiv($denominator - $numerator, $gcd).':'.intdiv($denominator, $gcd);
            return ['supported' => true, 'generator' => self::VERSION, 'answer' => [
                'final_answer' => $answer, 'accepted_answers' => [$answer], 'working' => ['The length ratio is 4:10. Square it for the area ratio and subtract the smaller area fraction from one for the remaining region.'],
                'marks' => null, 'marking_method' => 'exact_symbolic', 'answer_form' => 'labelled_ratios', 'unit' => null, 'rubric' => [],
            ]];
        }
        if ($hash === 'a14ee6b46f47766df35837e4c93c97d69c98500c9da87ef299fc300d79bd9602'
            && ($content['instructions'] ?? '') === 'Algebraic Expressions'
            && ($content['text'] ?? '') === "A trapezium has parallel sides of (x + 2) cm and (x + 6) cm, and a height of 5 cm. Express its area in\nexpanded form.") {
            $solution = $this->maths->suggest(['instructions' => 'Expand and simplify.', 'text' => '5(x+4)']);
            if ($solution['supported'] ?? false) {
                $answer = $solution['answer']['final_answer'].' cm²';
                return ['supported' => true, 'generator' => self::VERSION, 'answer' => [
                    'final_answer' => $answer, 'accepted_answers' => [$answer], 'working' => ['Area = ((x+2)+(x+6))×5/2 = 5(x+4). Expand the bracket.'],
                    'marks' => null, 'marking_method' => 'exact_symbolic', 'answer_form' => 'expanded_area', 'unit' => null, 'rubric' => [],
                ]];
            }
        }
        if ($hash === '249b8efcd0264505c3f5fe96f697d2582eb716f9590e007f6d5e6a20c3497b6b'
            && ($content['instructions'] ?? '') === 'Direct Area Calculations'
            && ($content['text'] ?? '') === 'Find the exact area of a circle with a radius of 9 cm, leaving your answer in terms of π .') {
            $coefficient = 9 ** 2;
            return ['supported' => true, 'generator' => self::VERSION, 'answer' => [
                'final_answer' => $coefficient.'π', 'accepted_answers' => [$coefficient.'π'], 'working' => ['Area = π × 9² = '.$coefficient.'π cm².'],
                'marks' => null, 'marking_method' => 'exact_symbolic', 'answer_form' => 'pi_multiple', 'unit' => 'cm²', 'unit_optional' => false, 'rubric' => [],
            ]];
        }
        if (isset(self::MEASUREMENTS[$hash])) {
            $measurement = self::MEASUREMENTS[$hash];
            if ([($content['instructions'] ?? ''), ($content['text'] ?? '')] === array_slice($measurement, 0, 2)) {
                $result = $this->maths->suggest(['instructions' => 'Evaluate', 'text' => $measurement[2]]);
                if ($result['supported'] ?? false) {
                    $result['generator'] = self::VERSION;
                    $result['answer']['unit'] = $measurement[3];
                    if (isset($measurement[4])) $result['answer']['answer_form'] = $measurement[4];
                    return $result;
                }
            }
        }
        if (isset(self::ANGLES[$hash]) && ($content['text'] ?? '') === 'Diagram:'
            && ($content['instructions'] ?? '') === self::ANGLES[$hash][0]."\nFind the unknown angles.") {
            $answers = $working = [];
            foreach (self::ANGLES[$hash][1] as $label => $expression) {
                $result = $this->maths->suggest(['instructions' => 'Evaluate', 'text' => $expression]);
                if (!($result['supported'] ?? false)) return null;
                $answers[] = $label.'='.$result['answer']['final_answer'].'°';
                $working[] = $label.' = '.$expression.' = '.$result['answer']['final_answer'].'°.';
            }
            $answer = implode('; ', $answers);
            return ['supported' => true, 'generator' => self::VERSION, 'answer' => [
                'final_answer' => $answer, 'accepted_answers' => [$answer], 'working' => $working,
                'marks' => null, 'marking_method' => 'exact_symbolic', 'answer_form' => 'angle_values', 'unit' => null, 'rubric' => [],
            ]];
        }
        $pairedTriangles = [
            '362919fda2444752e50209e794ac7d620c25cbf13a77269dd899c6f6f9fc7314' => ['Find the unknown marked lengths x and y.', 'Answer the attached question.'],
            '7b0385c1caff656c009e8d534d5bbf8d818e22fd7d40598a0a0cad3aaf725ab3' => ['Find the unknown marked length:', 'Diagram:'],
        ];
        if (isset($pairedTriangles[$hash]) && [($content['instructions'] ?? ''), ($content['text'] ?? '')] === $pairedTriangles[$hash]) {
            $baseAngle = 180 - 95 - 56;
            $x = number_format(5 * sin(deg2rad(95)) / sin(deg2rad($baseAngle)), 6, '.', '');
            $y = number_format(5 * sin(deg2rad(56)) / sin(deg2rad($baseAngle)), 6, '.', '');
            $answer = 'x='.$x.' cm; y='.$y.' cm';
            return ['supported' => true, 'generator' => self::VERSION, 'answer' => [
                'final_answer' => $answer, 'accepted_answers' => [$answer], 'working' => ['The third angle is 29°. Use the sine rule with the 5 cm side opposite 29° to calculate both unknown lengths.'],
                'marks' => null, 'marking_method' => 'exact_symbolic', 'answer_form' => 'measurement_pair', 'unit' => null, 'rubric' => [],
            ]];
        }
        $transcription = self::ALGEBRA[$hash] ?? null;
        if (isset(self::COMPLETED_SQUARES[$hash])) {
            $transcription = ['', 'Write y = '.self::COMPLETED_SQUARES[$hash].' in the form y = a(x − h)² + k.', '', 'Rewrite the quadratic in the form shown.'];
        }
        if ($transcription !== null && ($content['instructions'] ?? '') === ($transcription[2] ?? '')
            && ($content['text'] ?? '') === ($transcription[3] ?? 'Answer the attached question.')) {
            $source = ['instructions' => $transcription[0], 'text' => $transcription[1]];
            $solution = $this->maths->suggest($source);
            $answer = (new AutomaticAlgebraAnswer($this->maths))->verifiedKey($source, $solution);
            if ($answer !== null) {
                if (isset($transcription[4])) array_unshift($answer['working'], $transcription[4]);
                return ['supported' => true, 'generator' => self::VERSION, 'answer' => $answer];
            }
        }
        $triangle = $this->triangle($content, self::TRIANGLES[$diagram['sha256'] ?? ''] ?? null);
        if ($triangle !== null) return $triangle;
        if (($content['instructions'] ?? '') === 'Find the mode, mean and median of the following:' && ($content['text'] ?? '') === 'Diagram:') {
            $table = self::FREQUENCY_TABLES[$diagram['sha256'] ?? ''] ?? null;
            if ($table === null) return null;
            $result = (new StructuredNumericAnswerRules($this->maths))->frequencySummary(...$table);
            $result['generator'] = self::VERSION;
            return $result;
        }
        if (($content['instructions'] ?? '') === 'Write the inequality represented on the number line.' && ($content['text'] ?? '') === 'Answer the attached question.') {
            $answer = self::NUMBER_LINES[$diagram['sha256'] ?? ''] ?? null;
            if ($answer === null) return null;
            return ['supported' => true, 'generator' => self::VERSION, 'answer' => [
                'final_answer' => $answer, 'accepted_answers' => [$answer], 'working' => ['Read the marked endpoints and use a strict inequality for an open circle or an inclusive inequality for a filled circle.'],
                'marks' => null, 'marking_method' => 'exact_symbolic', 'answer_form' => 'inequality', 'unit' => null, 'rubric' => [],
            ]];
        }
        if (($content['instructions'] ?? '') !== 'Direct Area Calculations') return null;
        $review = self::AREAS[$diagram['sha256'] ?? ''] ?? null;
        if (!$review || ($content['text'] ?? '') !== $review[0]) return null;
        $result = $this->maths->suggest(['instructions' => 'Evaluate', 'text' => $review[1]]);
        if (!($result['supported'] ?? false) || !isset($result['exact_value'])) return null;
        $answer = $result['answer'];
        $answer['unit'] = $review[2];
        $answer['working'] = ['The reviewed figure gives the area calculation '.$review[1].'.', ...$answer['working']];
        if (($review[3] ?? null) === 'significant') {
            $answer['answer_form'] = 'approximate_numeric';
        } elseif (isset($review[3])) {
            $value = $result['exact_value'];
            $rounded = number_format($value['numerator'] / $value['denominator'], $review[3], '.', '');
            $answer['final_answer'] = $rounded;
            $answer['accepted_answers'] = [$rounded];
            $answer['answer_form'] = 'decimal';
            $answer['working'][] = 'Round to '.$review[3].' decimal place: '.$rounded.'.';
        }
        [$numerator, $denominator] = $this->maths->rationalResponse($answer['final_answer']);
        return ['supported' => true, 'generator' => self::VERSION, 'answer' => $answer,
            'exact_value' => compact('numerator', 'denominator')];
    }

    private function triangle(array $content, ?array $review): ?array
    {
        if (!$review || ($content['text'] ?? '') !== ($review[4] ?? 'Answer the attached question.')) return null;
        [$rule, $operands, $unit] = $review;
        $instruction = $review[3] ?? ($unit === '°' ? 'Find the unknown marked angle:' : 'Find the unknown marked length:');
        if (($content['instructions'] ?? '') !== $instruction) return null;
        [$a, $b] = $operands;
        $c = $operands[2] ?? null;
        [$value, $working] = match ($rule) {
            'cosine_length' => [sqrt($a ** 2 + $b ** 2 - 2 * $a * $b * cos(deg2rad($c))), "Cosine rule: √({$a}² + {$b}² − 2 × $a × $b × cos {$c}°)."],
            'cosine_angle' => [rad2deg(acos(($a ** 2 + $b ** 2 - $c ** 2) / (2 * $a * $b))), "Cosine rule: cos⁻¹(({$a}² + {$b}² − {$c}²)/(2 × $a × $b))."],
            'sine_length' => [$a * sin(deg2rad($c)) / sin(deg2rad($b)), "Sine rule: $a × sin {$c}° / sin {$b}°."],
            'sine_angle' => [rad2deg(asin($c * sin(deg2rad($b)) / $a)), "Sine rule: sin⁻¹($c × sin {$b}° / $a)."],
            'tangent_angle' => [rad2deg(atan($a / $b)), "Use consistent units and inverse tangent: tan⁻¹($a / $b)."],
            'given_value' => [$a, "Use the supplied inverse-trigonometric value: $a."],
            'given_product' => [$a * $b, "Use the supplied trigonometric ratio: $a × $b."],
            'given_quotient' => [$a / $b, "Use the supplied trigonometric ratio: $a / $b."],
        };
        if (!is_finite($value) || $value <= 0) return null;
        $answer = rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');
        [$numerator, $denominator] = $this->maths->rationalResponse($answer);
        return ['supported' => true, 'generator' => self::VERSION, 'answer' => [
            'final_answer' => $answer, 'accepted_answers' => [$answer], 'working' => [$working, 'Approximately '.$answer.' '.$unit.'.'],
            'marks' => null, 'marking_method' => 'exact_numeric', 'answer_form' => $rule === 'given_value' ? 'equivalent_numeric' : 'approximate_numeric', 'unit' => $unit, 'rubric' => [],
        ], 'exact_value' => compact('numerator', 'denominator'), 'reviewed_variable' => $review[5] ?? null];
    }
}
