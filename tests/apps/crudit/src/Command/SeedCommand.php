<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Client;
use App\Entity\Intervention;
use App\Entity\Label;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

#[AsCommand(name: 'app:seed', description: 'Creates the schema and a few clients (the test application has no migration)')]
class SeedCommand extends Command
{
    private const FRONT = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 48"><rect width="64" height="48" fill="#dbeafe"/><rect x="10" y="18" width="44" height="26" fill="#1e40af"/><rect x="26" y="28" width="12" height="16" fill="#fff"/></svg>';

    public function __construct(
        private readonly EntityManagerInterface $em,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $tool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);

        // The tags of the clients (lot 3.3.e)
        $labels = Label::samples();
        foreach ($labels as $label) {
            $this->em->persist($label);
        }

        $statuses = ['prospect', 'customer', 'lost'];
        foreach (range(1, 25) as $i) {
            $client = (new Client())
                ->setName(sprintf('Client %02d', $i))
                ->setEmail(sprintf('client%02d@example.org', $i))
                ->setActive(0 !== $i % 4)
                ->setCreatedAt(new \DateTime(sprintf('2026-01-%02d', $i)));
            // The fields of lot 3.4.a; every fifth client has none (empty values)
            if (0 !== $i % 5) {
                $client
                    ->setPhone(sprintf('+336123456%02d', $i))
                    ->setWebsite(sprintf('https://www.client%02d.example/', $i))
                    ->setAmount(sprintf('%d.%02d', $i * 137, $i))
                    ->setProgress(($i * 9) % 121)
                    ->setBudgetUsed($i * 7)
                    ->setColor(sprintf('#%02x77a8', $i * 9))
                    ->setNotes(sprintf("**Client %02d**: a note long enough to be clamped on two lines in the table, and shown whole in its card and on its record.", $i))
                    ->setStatus($statuses[$i % 3])
                    ->setBlocked(0 === $i % 3)
                    ->setTags(['vip', sprintf('zone %d', $i % 4)])
                    // Lot 3.2.c: a description in the default locale (English), the other locales empty; a recurrence
                    // of each form of the widget, and one it cannot show (typed as a text)
                    ->setDescription(sprintf('Maintenance of the equipment of client %02d.', $i))
                    ->setCron(['30 8 * * 1,4', '0 18 15 * *', '0 7 * * *', '*/15 6-20 * * 1-5'][$i % 4]);
            }
            // The file already sent of the client 1 (lot 3.2.c): an image, its size and original name kept by Vich
            if (1 === $i) {
                $directory = $this->projectDir . '/public/uploads/clients';
                (new Filesystem())->dumpFile($directory . '/front-6745a1b2c3d4e.svg', self::FRONT);
                $client
                    ->setAttachmentName('front-6745a1b2c3d4e.svg')
                    ->setAttachmentOriginalName('front of the shop.svg')
                    ->setAttachmentMimeType('image/svg+xml')
                    ->setAttachmentSize(\strlen(self::FRONT));
            }
            // Lot 3.3.e: the client 1 has a tag of a group and the one without a group
            if (1 === $i) {
                $client->addLabel($labels['Lift'])->addLabel($labels['Key holder']);
            }
            $this->em->persist($client);
        }
        // Interventions in each state of their workflow (lot 3.4.c); INT-01 has no technician: it cannot be planned
        $interventions = [];
        foreach (['to_plan', 'to_plan', 'planned', 'in_progress', 'done', 'cancelled'] as $i => $status) {
            // The record (lot 3.3.a): INT-02 is late by 5 days (an alert), INT-03 is planned in 3 days
            $this->em->persist($interventions[] = (new Intervention())
                ->setReference(sprintf('INT-%02d', $i + 1))
                ->setTechnician(0 === $i ? null : 'Camille Martin')
                ->setStatus($status)
                ->setPlannedOn(0 === $i ? null : new \DateTime(sprintf('%+d days', ($i - 1) * 8 - 5)))
                ->setAmount(sprintf('%d.50', 120 * ($i + 1)))
                ->setDescription(1 === $i ? "Replace the boiler of the hotel.\nThe access code is in the file." : null)
                ->setUpdatedAt(1 === $i ? new \DateTime('-1 day') : null)
                ->setUpdatedBy(1 === $i ? 'Léa Martin' : null));
        }
        // Their history (lot 3.3.d). INT-04 created planned, with another technician and amount, without date: changed
        // by Léa Martin, then started by Camille Martin (a transition). Its last values are the ones of the loop. The
        // authors and the dates are written afterwards: without a user logged in, Gedmo has none.
        $history = $interventions[3];
        $final = [$history->getTechnician(), $history->getAmount(), $history->getPlannedOn()];
        $history->setStatus('planned')->setTechnician('Léa Martin')->setAmount('450.00')->setPlannedOn(null);
        $this->em->flush();
        $history->setTechnician($final[0])->setAmount($final[1])->setPlannedOn($final[2]);
        $this->em->flush();
        $history->setStatus('in_progress');
        $this->em->flush();
        $connection = $this->em->getConnection();
        $connection->executeStatement(
            "UPDATE ext_log_entries SET username = 'Camille Martin', logged_at = ?",
            [(new \DateTime('-3 days 09:30'))->format('Y-m-d H:i:s')],
        );
        foreach ([2 => ['Léa Martin', '-1 day 14:05'], 3 => ['Camille Martin', '-2 hours']] as $version => [$author, $date]) {
            $connection->executeStatement(
                'UPDATE ext_log_entries SET username = ?, logged_at = ? WHERE object_id = ? AND version = ?',
                [$author, (new \DateTime($date))->format('Y-m-d H:i:s'), (string) $history->getId(), $version],
            );
        }
        $output->writeln('25 clients, 6 interventions.');

        return Command::SUCCESS;
    }
}
