<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

final class GroupPolicyType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $labels=[]; $ids=[];
        foreach ($options['brands'] as $row) {
            $id=(int)$row['id_manufacturer']; $ids[]=$id; $labels[$id]=$row['name'];
        }
        $builder
            ->add('enabled',CheckboxType::class,['label'=>'Questo gruppo abilita l’accesso B2B','required'=>false])
            ->add('brand_ids',ChoiceType::class,[
                'label'=>'Marchi autorizzati','choices'=>$ids,
                'choice_label'=>static fn(int $id): string => $labels[$id].' (#'.$id.')',
                'multiple'=>true,'expanded'=>true,'required'=>false,
            ])
            ->add('revision',HiddenType::class,[
                'constraints'=>[new NotBlank(),new Regex('/\A(?:0|[1-9][0-9]{0,17})\z/')],
            ])
            ->add('save',SubmitType::class,['label'=>'Salva associazioni']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('brands');
        $resolver->setAllowedTypes('brands','array');
        $resolver->setDefaults(['data_class'=>null,'csrf_protection'=>true,'csrf_token_id'=>'b2bbrandaccess_policy','allow_extra_fields'=>false]);
    }
}
