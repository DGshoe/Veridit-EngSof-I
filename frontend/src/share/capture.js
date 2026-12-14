// Capture formats offered by the Evidence service (POST /captures, field "type").
// costKey: key of the price in Commerce's GET /credits/costs ({ imagem: 1, video: 2 }).
export const CAPTURE_FORMATS = [
  {
    type: 'IMAGE',
    costKey: 'imagem',
    label: 'Captura de tela',
    shortLabel: 'Imagem',
    description: 'Imagem da página inteira, com toda a rolagem.',
    processingLabel: 'Capturando página',
  },
  {
    type: 'VIDEO',
    costKey: 'video',
    label: 'Vídeo de navegação',
    shortLabel: 'Vídeo',
    description: 'Gravação da página carregando e sendo rolada até o fim.',
    processingLabel: 'Gravando navegação',
  },
];

export const captureFormat = (type) => CAPTURE_FORMATS.find((format) => format.type === type);

export const captureTypeLabel = (type) => captureFormat(type)?.shortLabel || type;

export const creditsLabel = (amount) => `${amount} ${amount === 1 ? 'crédito' : 'créditos'}`;
