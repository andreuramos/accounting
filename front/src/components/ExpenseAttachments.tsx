import {
  ActionIcon,
  Button,
  Center,
  FileButton,
  Group,
  Image,
  Modal,
  Paper,
  Popover,
  SimpleGrid,
  Stack,
  Text,
  Title,
  Tooltip,
  UnstyledButton,
} from '@mantine/core';
import { notifications } from '@mantine/notifications';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { IconDownload, IconFileTypePdf, IconPhoto, IconTrash, IconUpload } from '@tabler/icons-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
  type AttachedTo,
  ATTACHMENT_ACCEPT,
  type Attachment,
  deleteAttachment,
  getAttachment,
} from '../api/attachments';
import type { ExpenseDetail } from '../api/expenses';
import { queryKeys } from '../api/queries';
import { useUploadAttachments } from '../api/useUploadAttachments';
import { formatFileSize } from '../lib/fileSize';
import { saveBlob } from '../lib/saveBlob';
import { useObjectUrl } from '../lib/useObjectUrl';

/** The files of an expense: pictures shown, PDFs downloaded, more added or one deleted. */
export function ExpenseAttachments({ expense }: { expense: ExpenseDetail }) {
  const { t } = useTranslation();
  const queryClient = useQueryClient();
  const upload = useUploadAttachments();
  const [uploading, setUploading] = useState(false);
  const transaction: AttachedTo = { direction: 'expense', id: expense.id };
  const refresh = async () => {
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: queryKeys.expense(String(expense.id)) }),
      queryClient.invalidateQueries({ queryKey: queryKeys.expenseLists }),
    ]);
  };
  const add = async (files: File[]) => {
    setUploading(true);
    try {
      const uploaded = await upload(transaction, files);
      if (uploaded > 0) {
        await refresh();
        notifications.show({ color: 'green', message: t('attachments.uploaded', { count: uploaded }) });
      }
    } finally {
      setUploading(false);
    }
  };

  return (
    <Paper withBorder radius="md" p="lg">
      <Group justify="space-between" mb="md">
        <Title order={4}>{t('attachments.title')}</Title>
        <FileButton multiple accept={ATTACHMENT_ACCEPT} onChange={add}>
          {(props) => (
            <Button {...props} variant="light" leftSection={<IconUpload size={16} />} loading={uploading}>
              {t('attachments.add')}
            </Button>
          )}
        </FileButton>
      </Group>
      {expense.attachments.length === 0 ? (
        <Text size="sm" c="dimmed">
          {t('attachments.none')}
        </Text>
      ) : (
        <SimpleGrid cols={{ base: 1, xs: 2, md: 3 }}>
          {expense.attachments.map((attachment) => (
            <AttachmentCard
              key={attachment.id}
              transaction={transaction}
              attachment={attachment}
              onDeleted={refresh}
            />
          ))}
        </SimpleGrid>
      )}
    </Paper>
  );
}

interface AttachmentProps {
  transaction: AttachedTo;
  attachment: Attachment;
  onDeleted: () => Promise<void>;
}

function AttachmentCard({ transaction, attachment, onDeleted }: AttachmentProps) {
  const { t } = useTranslation();
  const isPicture = attachment.mime_type !== 'application/pdf';
  const file = useQuery({
    queryKey: queryKeys.attachment(transaction.id, attachment.id),
    queryFn: () => getAttachment(transaction, attachment.id),
    enabled: isPicture,
    staleTime: Infinity,
  });
  const url = useObjectUrl(file.data ?? null);
  // HEIC: only Safari shows it
  const [cannotShow, setCannotShow] = useState(false);
  const [viewing, setViewing] = useState(false);
  const download = async () => {
    try {
      saveBlob(file.data ?? (await getAttachment(transaction, attachment.id)), attachment.filename);
    } catch (error) {
      notifications.show({
        color: 'red',
        message: t('attachments.downloadFailed', { name: attachment.filename, message: (error as Error).message }),
      });
    }
  };
  const shown = isPicture && url && !cannotShow;

  return (
    <Paper withBorder radius="sm" p="xs">
      {shown ? (
        <UnstyledButton
          display="block"
          w="100%"
          onClick={() => setViewing(true)}
          aria-label={t('attachments.view', { name: attachment.filename })}
        >
          <Image src={url} alt={attachment.filename} h={140} fit="cover" radius="sm" onError={() => setCannotShow(true)} />
        </UnstyledButton>
      ) : (
        <Center h={140} bg="var(--mantine-color-gray-0)" style={{ borderRadius: 'var(--mantine-radius-sm)' }}>
          <Stack align="center" gap={4} px="sm">
            {isPicture ? (
              <IconPhoto size={36} color="var(--mantine-color-gray-5)" />
            ) : (
              <IconFileTypePdf size={36} color="var(--mantine-color-red-6)" />
            )}
            {cannotShow && (
              <Text size="xs" c="dimmed" ta="center">
                {t('attachments.cannotShow')}
              </Text>
            )}
          </Stack>
        </Center>
      )}
      <Group justify="space-between" mt="xs" wrap="nowrap" gap="xs">
        <Stack gap={0} miw={0}>
          <Text size="sm" truncate title={attachment.filename}>
            {attachment.filename}
          </Text>
          <Text size="xs" c="dimmed">
            {formatFileSize(attachment.size_bytes)}
          </Text>
        </Stack>
        <Group gap={4} wrap="nowrap">
          <Tooltip label={t('attachments.download')}>
            <ActionIcon
              variant="subtle"
              aria-label={t('attachments.downloadFile', { name: attachment.filename })}
              onClick={download}
            >
              <IconDownload size={18} />
            </ActionIcon>
          </Tooltip>
          <DeleteAttachmentButton transaction={transaction} attachment={attachment} onDeleted={onDeleted} />
        </Group>
      </Group>
      {shown && (
        <Modal opened={viewing} onClose={() => setViewing(false)} title={attachment.filename} size="xl" centered>
          <Image src={url} alt={attachment.filename} />
        </Modal>
      )}
    </Paper>
  );
}

function DeleteAttachmentButton({ transaction, attachment, onDeleted }: AttachmentProps) {
  const { t } = useTranslation();
  const queryClient = useQueryClient();
  const [confirming, setConfirming] = useState(false);
  const remove = useMutation({
    mutationFn: () => deleteAttachment(transaction, attachment.id),
    onSuccess: async () => {
      await onDeleted();
      queryClient.removeQueries({ queryKey: queryKeys.attachment(transaction.id, attachment.id) });
      notifications.show({ color: 'green', message: t('attachments.deleted', { name: attachment.filename }) });
    },
    onError: (error) =>
      notifications.show({
        color: 'red',
        message: t('attachments.deleteFailed', { name: attachment.filename, message: error.message }),
      }),
  });

  return (
    <Popover opened={confirming} onChange={setConfirming} position="bottom-end" withArrow trapFocus>
      <Popover.Target>
        <ActionIcon
          variant="subtle"
          color="red"
          aria-label={t('attachments.deleteFile', { name: attachment.filename })}
          onClick={() => setConfirming((open) => !open)}
        >
          <IconTrash size={18} />
        </ActionIcon>
      </Popover.Target>
      <Popover.Dropdown>
        <Stack gap="xs">
          <Text size="sm">{t('attachments.deleteConfirm', { name: attachment.filename })}</Text>
          <Group justify="flex-end" gap="xs">
            <Button variant="default" size="xs" onClick={() => setConfirming(false)}>
              {t('common.cancel')}
            </Button>
            <Button color="red" size="xs" loading={remove.isPending} onClick={() => remove.mutate()}>
              {t('attachments.delete')}
            </Button>
          </Group>
        </Stack>
      </Popover.Dropdown>
    </Popover>
  );
}
