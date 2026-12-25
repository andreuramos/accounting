import { request, requestJson } from './client';

export const ATTACHMENT_MAX_BYTES = 10 * 1024 * 1024;
// the extension too: some systems give a HEIC file no MIME type, and the picker would hide it
export const ATTACHMENT_ACCEPT = 'application/pdf,image/jpeg,image/png,image/heic,.heic';

export type AttachmentMimeType = 'application/pdf' | 'image/jpeg' | 'image/png' | 'image/heic';

/** A file of an income or an expense: its invoice or ticket, as a PDF or a picture. */
export interface Attachment {
  id: number;
  filename: string;
  mime_type: AttachmentMimeType;
  size_bytes: number;
}

/** The income or expense the files belong to. */
export interface AttachedTo {
  direction: 'income' | 'expense';
  id: number;
}

const attachmentsPath = ({ direction, id }: AttachedTo) => `${direction}/${id}/attachment`;

export function uploadAttachment(transaction: AttachedTo, file: File) {
  const body = new FormData();
  body.append('file', file);
  return requestJson<Attachment>(attachmentsPath(transaction), { method: 'POST', body });
}

export async function getAttachment(transaction: AttachedTo, attachmentId: number): Promise<Blob> {
  const response = await request(`${attachmentsPath(transaction)}/${attachmentId}`);
  return response.blob();
}

export const deleteAttachment = (transaction: AttachedTo, attachmentId: number) =>
  request(`${attachmentsPath(transaction)}/${attachmentId}`, { method: 'DELETE' });
